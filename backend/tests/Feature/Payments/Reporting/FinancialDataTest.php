<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\CashHandoverLine;
use App\Models\RefundObligation;
use App\Models\RefundPayout;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\SettlementCorrection;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\ReleaseRetainedCash;
use App\Modules\Payments\CashClose\Actions\ResolveCashHandover;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Reporting\Financial\Services\CashReportData;
use App\Modules\Reporting\Financial\Services\HandoverReportData;
use App\Modules\Reporting\Financial\Services\ReceiptReportData;
use App\Modules\Reporting\Financial\Services\RefundReportData;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Payments\CashClose\CashCloseCommandTestCase;
use Tests\Unit\Shared\FrozenClock;

final class FinancialDataTest extends CashCloseCommandTestCase
{
    public function test_original_session_witness_selects_zero_effect_revision_and_excludes_same_clock_postclose_customer_correction(): void
    {
        $receipt = $this->prepareCorrectionReceipt('1000000', '300000', '100000');
        $metadata = $this->createCorrection([...$this->correctionAmountInput($receipt, '400000'), 'actual_historical_change' => '100000']);
        $this->approveCorrection($metadata);
        $count = $this->closeCashCount($this->beginCashCount());
        $this->assertSame([], $count->source_manifest['corrections']);
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'report-next-period', ['start_date' => '2026-12-05', 'end_date' => '2026-12-06']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'report-next-active', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->batch->effective_business_period_id = $period['document_id'];
        $this->checkoutSession = $this->openCash(key: 'report-next-cash');
        $this->shift = $this->checkoutSession->shift_id;
        $this->approveCorrection($this->createCorrection($this->correctionCustomerInput($receipt), 'report-customer-request'), 'report-customer-approve');
        $before = $this->rowDigests();
        $original = $this->report(ReceiptReportData::class, mode: 'ORIGINAL');
        $effective = $this->report(ReceiptReportData::class);
        $this->assertSame(['300000', '0', '300000'], [$original['summary']['debt_collection_amount'], $original['summary']['historical_refund_amount'], $original['summary']['retained_amount']]);
        $this->assertSame(['100000', '200000', '300000'], [$effective['summary']['debt_collection_amount'], $effective['summary']['historical_refund_amount'], $effective['summary']['retained_amount']]);
        $originalReceipt = array_values(array_filter($original['rows'], fn (array $row): bool => $row['row_type'] === 'RECEIPT'))[0];
        $this->assertSame(2, $originalReceipt['source_version']);
        $this->assertSame(['400000', '100000', $count->id], [$originalReceipt['amount_tendered'], $originalReceipt['change_amount'], $originalReceipt['cash_count_id']]);
        $cash = $this->report(CashReportData::class);
        $closed = array_values(array_filter($cash['rows'], fn (array $row): bool => $row['basis'] === 'CLOSED'))[0];
        $this->assertSame(['300000', '300000', '0'], [$closed['expected_amount'], $closed['counted_amount'], $closed['difference_amount']]);
        $this->assertArrayNotHasKey('expected_amount', $cash['summary']);
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_historical_refund_reservation_and_two_actual_payouts_do_not_rewrite_receipt_received_or_cash_at_prior_moment(): void
    {
        $receipt = $this->prepareCorrectionReceipt('1000000', '300000', '100000');
        $this->approveCorrection($this->createCorrection($this->correctionCustomerInput($receipt)));
        $obligation = RefundObligation::query()->sole();
        $this->at('2026-12-02T11:00:00Z');
        $first = $this->createIntent($obligation, '100000');
        $this->at('2026-12-02T12:00:00Z');
        $input = $this->confirmationInput($first, '100000');
        app(PostRefundPayout::class)->handle($this->actor, 'report-payout-one', $input);
        app(PostRefundPayout::class)->handle($this->actor, 'report-payout-one-alias', $input);
        $this->at('2026-12-02T13:00:00Z');
        $second = $this->createIntent($obligation->fresh(), '100000', 'report-intent-two', 'REPORT-02');
        app(PostRefundPayout::class)->handle($this->actor, 'report-payout-two', $this->confirmationInput($second, '100000'));
        $before = $this->rowDigests();
        $reserved = $this->report(RefundReportData::class, '2026-12-02T11:00:00Z');
        $partial = $this->report(RefundReportData::class, '2026-12-02T12:00:00Z');
        $final = $this->report(RefundReportData::class);
        $this->assertSame(['0', '200000', '100000', '100000'], [$reserved['summary']['actual_paid_amount'], $reserved['summary']['remaining_amount'], $reserved['summary']['reserved_amount'], $reserved['summary']['available_amount']]);
        $this->assertSame(['100000', '100000'], [$partial['summary']['actual_paid_amount'], $partial['summary']['remaining_amount']]);
        $this->assertSame(['200000', '0', '0'], [$final['summary']['actual_paid_amount'], $final['summary']['remaining_amount'], $final['summary']['reserved_amount']]);
        $receiptReport = $this->report(ReceiptReportData::class);
        $this->assertSame(['300000', '100000', '200000'], [$receiptReport['summary']['retained_amount'], $receiptReport['summary']['debt_collection_amount'], $receiptReport['summary']['historical_refund_amount']]);
        $cash = $this->report(CashReportData::class, '2026-12-02T11:00:00Z');
        $this->assertSame(['300000', '100000', '200000'], [$cash['rows'][0]['expected_amount'], $cash['rows'][0]['reserved_amount'], $cash['rows'][0]['available_amount']]);
        $cash = $this->report(CashReportData::class);
        $this->assertSame(['100000', '200000'], [$cash['rows'][0]['expected_amount'], $cash['summary']['actual_payout_amount']]);
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_retained_child_historical_receipt_and_paper_resolution_conserve_root_without_double_counting(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->closeCashCount($this->beginCashCount());
        $receiver = User::factory()->create();
        $receiver->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $receiver->sites()->attach($this->site);
        $created = app(CreateCashHandover::class)->handle($this->actor, 'report-handover', ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'report-send', ['handover_id' => $created['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => 'RETAINED', 'recipient_id' => $this->actor->id, 'amount' => '500000']]]);
        $root = CashHandoverLine::query()->sole();
        $this->at('2026-12-02T11:00:00Z');
        $child = app(ReleaseRetainedCash::class)->handle($this->actor, 'report-release', ['handover_line_id' => $root->id, 'expected_version' => 1,
            'destination_type' => 'NEXT_SHIFT', 'recipient_id' => $receiver->id, 'amount' => '300000']);
        $frozenPending = $this->report(HandoverReportData::class, '2026-12-02T11:00:00Z');
        $this->at('2026-12-02T12:00:00Z');
        app(ReceiveCashHandover::class)->handle($receiver, 'report-receive', ['handover_line_id' => $child['document_id'], 'expected_version' => 1,
            'actual_amount' => '200000', 'evidence_note' => 'Đã nhận đúng hai trăm nghìn đồng.']);
        $this->at('2026-12-02T13:00:00Z');
        app(ResolveCashHandover::class)->handle($this->actor, 'report-paper', ['handover_line_id' => $child['document_id'], 'expected_version' => 2,
            'amount' => '50000', 'responsible_user_id' => $this->actor->id, 'reason' => 'Ghi nhận trách nhiệm phần thiếu.', 'evidence_note' => 'Không phải thực nhận thêm tiền.']);
        $before = $this->rowDigests();
        $pending = $this->report(HandoverReportData::class, '2026-12-02T11:00:00Z');
        $this->assertSame($frozenPending, $pending);
        $received = $this->report(HandoverReportData::class, '2026-12-02T12:00:00Z');
        $final = $this->report(HandoverReportData::class);
        $this->assertSame(['500000', '0', '500000', '200000'], [$pending['summary']['sent_amount'], $pending['summary']['accepted_amount'], $pending['summary']['outstanding_amount'], $pending['summary']['unassigned_retained_amount']]);
        $this->assertSame(['200000', '300000'], [$received['summary']['accepted_amount'], $received['summary']['outstanding_amount']]);
        $this->assertSame(['500000', '200000', '50000', '250000', '200000', '200000'], [$final['summary']['sent_amount'], $final['summary']['accepted_amount'], $final['summary']['documented_amount'], $final['summary']['outstanding_amount'], $final['summary']['unassigned_retained_amount'], $final['summary']['unused_next_shift_amount']]);
        $this->assertCount(1, $final['rows']);
        $this->assertSame('50000', $final['rows'][0]['children'][0]['outstanding_amount']);
        $this->assertNull($final['rows'][0]['activity_period_id']);
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_original_without_posted_count_is_explicitly_unavailable_while_effective_retains_the_proven_receipt(): void
    {
        $this->prepareCorrectionReceipt('1000000', '300000');
        $before = $this->rowDigests();
        $original = $this->report(ReceiptReportData::class, mode: 'ORIGINAL');
        $cash = $this->report(CashReportData::class, mode: 'ORIGINAL');
        $this->assertSame([0, 1, '0'], [$original['summary']['receipt_count'], $original['summary']['unavailable_count'], $original['summary']['retained_amount']]);
        $this->assertSame('ORIGINAL_COUNT_UNAVAILABLE', $original['rows'][0]['unavailable_reason']);
        $this->assertArrayNotHasKey('retained_amount', $original['rows'][0]);
        $this->assertSame(['LEGACY_UNAVAILABLE', null, null], [$cash['rows'][0]['basis'], $cash['rows'][0]['expected_amount'], $cash['rows'][0]['available_amount']]);
        $this->assertSame('300000', $this->report(ReceiptReportData::class)['summary']['retained_amount']);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_customer_filter_uses_attribution_segments_for_receipt_and_signed_correction_activity(): void
    {
        $receipt = $this->prepareCorrectionReceipt('1000000', '300000', '100000');
        $oldCustomer = $receipt->customer_id;
        $this->approveCorrection($this->createCorrection($this->correctionCustomerInput($receipt)));
        $newCustomer = $this->correctCustomer->id;
        $before = $this->rowDigests();
        $old = $this->report(ReceiptReportData::class, extra: ['customer_id' => $oldCustomer]);
        $new = $this->report(ReceiptReportData::class, extra: ['customer_id' => $newCustomer]);
        $this->assertSame(['0', '-300000', '-300000'], [$old['summary']['retained_amount'], $old['summary']['correction_debt_collection_delta'], $old['summary']['correction_retained_delta']]);
        $this->assertSame(['300000', '100000', '200000', '300000'], [$new['summary']['retained_amount'], $new['summary']['correction_debt_collection_delta'], $new['summary']['correction_refund_delta'], $new['summary']['correction_retained_delta']]);
        $this->assertSame(0, $old['summary']['receipt_count']);
        $this->assertSame(1, $new['summary']['receipt_count']);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_as_of_waits_for_primary_completion_and_terminal_alias_never_changes_the_historical_marker(): void
    {
        $receipt = $this->prepareCorrectionReceipt('1000000', '300000', '100000');
        app()->instance(Clock::class, new AdvancingReportClock(new DateTimeImmutable('2026-12-02T11:00:00Z')));
        $source = $this->approveCorrection($this->createCorrection($this->correctionCustomerInput($receipt)));
        $correction = SettlementCorrection::query()->findOrFail($source['document_id']);
        $claim = RequestResult::query()->findOrFail($correction->approve_request_result_id);
        $this->assertTrue($correction->posted_at->lessThan($claim->posted_at));
        $between = $correction->posted_at->format('Y-m-d\TH:i:s.u\Z');
        $historical = $this->report(ReceiptReportData::class, $between);
        $this->assertSame(['300000', '0', 0], [$historical['summary']['debt_collection_amount'], $historical['summary']['historical_refund_amount'], $historical['summary']['correction_count']]);
        $this->assertSame(0, $this->report(RefundReportData::class, $between)['summary']['obligation_count']);
        $atCompletion = $claim->posted_at->format('Y-m-d\TH:i:s.u\Z');
        $this->assertSame('200000', $this->report(RefundReportData::class, $atCompletion)['summary']['remaining_amount']);
        $obligation = RefundObligation::query()->sole();
        $intent = $this->createIntent($obligation);
        $input = $this->confirmationInput($intent);
        app(PostRefundPayout::class)->handle($this->actor, 'report-advancing-post', $input);
        $payout = RefundPayout::query()->sole();
        $primary = RequestResult::query()->findOrFail($payout->request_result_id);
        $this->assertTrue($payout->posted_at->lessThan($primary->posted_at));
        $during = $payout->posted_at->format('Y-m-d\TH:i:s.u\Z');
        $beforeAlias = $this->report(RefundReportData::class, $during);
        $this->assertSame(['0', '100000', '200000'], [$beforeAlias['summary']['actual_paid_amount'], $beforeAlias['summary']['reserved_amount'], $beforeAlias['summary']['remaining_amount']]);
        $cash = $this->report(CashReportData::class, $during);
        $this->assertSame(['300000', '100000'], [$cash['rows'][0]['expected_amount'], $cash['rows'][0]['reserved_amount']]);
        app(PostRefundPayout::class)->handle($this->actor, 'report-advancing-alias', $input);
        $this->assertSame($beforeAlias, $this->report(RefundReportData::class, $during));
        $this->assertSame('100000', $this->report(RefundReportData::class, $primary->posted_at->format('Y-m-d\TH:i:s.u\Z'))['summary']['actual_paid_amount']);
        $this->assertLedgersReconcile();
    }

    public function test_historical_reader_still_rejects_corrupted_future_committed_claim_instead_of_hiding_it(): void
    {
        $receipt = $this->prepareCorrectionReceipt('1000000', '300000', '100000');
        $this->at('2026-12-02T11:00:00Z');
        $result = $this->approveCorrection($this->createCorrection($this->correctionCustomerInput($receipt)));
        $source = SettlementCorrection::query()->findOrFail($result['document_id']);
        $claim = RequestResult::query()->findOrFail($source->approve_request_result_id);
        $payload = $claim->result_payload;
        $payload['status'] = 'REJECTED';
        DB::table('request_results')->where('id', $claim->id)->update(['result_payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);
        $before = $this->rowDigests();
        try {
            $this->report(ReceiptReportData::class, '2026-12-02T10:30:00Z');
            $this->fail('A historical cutoff must not bypass proof of the full committed chain.');
        } catch (DomainError $error) {
            $this->assertSame('CORRECTION_COMMAND_PROOF', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    /** @param class-string $service
     * @param  array<string,mixed>  $extra
     * @param  list<string>|null  $periodIds
     * @return array<string,mixed>
     */
    private function report(string $service, ?string $asOf = null, string $mode = 'EFFECTIVE', array $extra = [], ?array $periodIds = null): array
    {
        $asOf ??= app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');

        return app(ReadSnapshot::class)->run(fn (Connection $db): array => app($service)->capture($db, ['site_ids' => [$this->site->id], 'as_of' => $asOf, 'mode' => $mode, ...$extra], $periodIds));
    }

    private function at(string $time): void
    {
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($time)));
    }
}

/** Actual command timestamps advance; no stored monetary row or completion time is fabricated. */
final class AdvancingReportClock implements Clock
{
    public function __construct(private DateTimeImmutable $next) {}

    public function now(): DateTimeImmutable
    {
        $now = $this->next;
        $this->next = $now->modify('+1 second');

        return $now;
    }
}
