<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\StockCount;
use App\Modules\Inventory\StockCountCommands;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Tests\Feature\Payments\CashClose\CashCloseCommandTestCase;
use Tests\Unit\Shared\FrozenClock;

final class CashDateWindowTest extends CashCloseCommandTestCase
{
    public function test_date_window_excludes_a_later_session_without_activity_in_the_window_at_a_common_later_as_of(): void
    {
        $this->prepareCorrectionReceipt('2000000', '1000000');
        $sessionA = $this->checkoutSession;
        $this->closeCashCount($this->beginCashCount());

        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-05T10:00:00Z')));
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'b18-date-period-b', ['start_date' => '2026-12-05', 'end_date' => '2026-12-06']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'b18-date-activate-b', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->batch->effective_business_period_id = $period['document_id'];
        $sessionB = $this->openCash(key: 'b18-date-open-b');
        $before = $this->rowDigests();

        $report = app(FinancialReportQuery::class)->read($this->actor, 'pay_cash', [
            'site_ids' => [$this->site->id], 'from_at' => '2026-12-02T00:00:00Z', 'to_at' => '2026-12-03T00:00:00Z',
            'as_of' => '2026-12-05T10:00:00Z',
        ]);

        $this->assertSame($before, $this->rowDigests());
        $this->assertSame('DATES', $report['filters']['period_mode']);
        $this->assertSame('1000000', $report['summary']['retained_receipts_amount']);
        $this->assertNotSame($sessionA->id, $sessionB->id);
        $this->assertSame([$sessionA->id], array_column($report['rows'], 'source_id'));
        $this->assertSame(1, $report['summary']['session_count']);
        $this->assertSame(['1000000', '1000000', '0'], [$report['rows'][0]['expected_amount'], $report['rows'][0]['counted_amount'], $report['rows'][0]['difference_amount']]);
        $this->assertLedgersReconcile();
    }

    public function test_a_later_receipt_selects_an_older_session_at_the_inclusive_start_but_not_the_exclusive_end(): void
    {
        $this->prepareCorrectionReceipt('2000000', '1000000');
        $this->at('2026-12-03T10:00:00Z');
        $this->collect('100000', 'b18-date-late-receipt');
        $before = $this->rowDigests();

        $beforeReceipt = $this->cashReport('2026-12-02T11:00:00Z', '2026-12-03T10:00:00Z');
        $atReceipt = $this->cashReport('2026-12-03T10:00:00Z', '2026-12-03T10:00:00.000001Z');

        $this->assertSame([], $beforeReceipt['rows']);
        $this->assertSame(0, $beforeReceipt['summary']['session_count']);
        $this->assertSame([$this->checkoutSession->id], array_column($atReceipt['rows'], 'source_id'));
        $this->assertSame(['1100000', '1100000', '100000'], [$atReceipt['rows'][0]['expected_amount'], $atReceipt['rows'][0]['retained_receipts_amount'], $atReceipt['summary']['retained_receipts_amount']]);
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_count_begin_and_close_select_an_older_session_without_a_new_cash_event(): void
    {
        $this->prepareCorrectionReceipt('2000000', '1000000');
        $this->at('2026-12-03T10:00:00Z');
        $count = $this->beginCashCount();
        $beforeBeginRead = $this->rowDigests();
        $begin = $this->cashReport('2026-12-03T10:00:00Z', '2026-12-03T10:01:00Z');
        $this->assertSame(['COUNTING', '1000000', '0'], [$begin['rows'][0]['basis'], $begin['rows'][0]['expected_amount'], $begin['summary']['retained_receipts_amount']]);
        $this->assertSame($beforeBeginRead, $this->rowDigests());

        $this->at('2026-12-03T11:00:00Z');
        $this->closeCashCount($count, '990000');
        $beforeCloseRead = $this->rowDigests();
        $close = $this->cashReport('2026-12-03T11:00:00Z', '2026-12-03T11:01:00Z');
        $this->assertSame(['CLOSED', '1000000', '990000', '-10000'], [$close['rows'][0]['basis'], $close['rows'][0]['expected_amount'], $close['rows'][0]['counted_amount'], $close['summary']['difference_amount']]);
        $this->assertSame($beforeCloseRead, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_count_cancellation_selects_an_older_session_and_uses_its_current_open_balance(): void
    {
        $this->prepareCorrectionReceipt('2000000', '1000000');
        $count = $this->beginCashCount();
        $this->at('2026-12-03T10:00:00Z');
        $stock = StockCount::query()->findOrFail($count->stock_count_id);
        app(StockCountCommands::class)->change($this->actor, $stock->id, 'b18-date-cancel-count', ['version' => $stock->version], 'cancel');
        $before = $this->rowDigests();

        $report = $this->cashReport('2026-12-03T10:00:00Z', '2026-12-03T10:01:00Z');

        $this->assertSame([$this->checkoutSession->id], array_column($report['rows'], 'source_id'));
        $this->assertSame(['OPEN', '1000000', '1000000', '0'], [$report['rows'][0]['basis'], $report['rows'][0]['expected_amount'], $report['rows'][0]['available_amount'], $report['summary']['retained_receipts_amount']]);
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_an_applied_correction_selects_an_older_session_without_a_new_cash_event(): void
    {
        $receipt = $this->prepareCorrectionReceipt('2000000', '1000000');
        $this->at('2026-12-03T10:00:00Z');
        $this->approveCorrection($this->createCorrection($this->correctionAmountInput($receipt, '800000')));
        $before = $this->rowDigests();

        $report = $this->cashReport('2026-12-03T10:00:00Z', '2026-12-03T10:01:00Z');

        $this->assertSame([$this->checkoutSession->id], array_column($report['rows'], 'source_id'));
        $this->assertSame(['800000', '-200000', '0'], [$report['rows'][0]['expected_amount'], $report['summary']['applied_retained_delta'], $report['summary']['retained_receipts_amount']]);
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    /** @return array<string,mixed> */
    private function cashReport(string $from, string $to): array
    {
        return app(FinancialReportQuery::class)->read($this->actor, 'pay_cash', ['site_ids' => [$this->site->id],
            'from_at' => $from, 'to_at' => $to, 'as_of' => app(Clock::class)->now()->format('Y-m-d\\TH:i:s.u\\Z')]);
    }

    private function at(string $instant): void
    {
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($instant)));
    }
}
