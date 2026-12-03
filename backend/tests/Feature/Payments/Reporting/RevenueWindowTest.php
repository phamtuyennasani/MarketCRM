<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\AuditLog;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Payments\CashClose\CashCloseCommandTestCase;

final class RevenueWindowTest extends CashCloseCommandTestCase
{
    /** @return array<string,array{string,string,int,string}> */
    public static function windowBoundaries(): array
    {
        return [
            'business time before end, completion after end' => ['2026-12-02T10:59:59.999999Z', '400000', 1, '10.000'],
            'business time exactly at exclusive end' => ['2026-12-02T11:00:00.000000Z', '0', 0, '0.000'],
        ];
    }

    #[DataProvider('windowBoundaries')]
    public function test_business_window_and_command_completion_have_independent_time_bounds(string $businessAt, string $expectedAmount, int $expectedOrders, string $expectedQuantity): void
    {
        $this->prepareCheckout();
        $clock = new class(new DateTimeImmutable($businessAt)) implements Clock
        {
            public function __construct(public DateTimeImmutable $instant) {}

            public function now(): DateTimeImmutable
            {
                return $this->instant;
            }
        };
        app()->instance(Clock::class, $clock);
        $completedAt = new DateTimeImmutable('2026-12-02T11:00:00.000001Z');
        $advanced = false;
        AuditLog::created(function (AuditLog $log) use ($clock, $completedAt, &$advanced): void {
            if ($log->operation === 'sales.post' && $log->action === 'sales.posted') {
                // The actual command has persisted its business documents and
                // will next return to CommandRunner for the completion stamp.
                $clock->instant = $completedAt;
                $advanced = true;
            }
        });
        $saleResult = $this->checkout('250000', 'b18-window-checkout');
        $this->assertTrue($advanced);
        $sale = Sale::query()->whereKey($saleResult['document_id'])->firstOrFail();
        $claim = RequestResult::query()->where('operation', 'sales.post')->where('request_key', 'b18-window-checkout')->sole();
        $this->assertSame($businessAt, $sale->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'));
        $this->assertSame('2026-12-02T11:00:00.000001Z', $claim->posted_at?->utc()->format('Y-m-d\TH:i:s.u\Z'));
        $this->assertSame($sale->id, $claim->result_reference);

        $input = ['site_ids' => [$this->site->id], 'from_at' => '2026-12-02T10:30:00.000000Z', 'to_at' => '2026-12-02T11:00:00.000000Z'];
        $before = $this->rowDigests();
        $query = app(FinancialReportQuery::class);
        $early = $query->read($this->actor, 'pay_revenue', [...$input, 'as_of' => '2026-12-02T11:00:00.000000Z']);
        $late = $query->read($this->actor, 'pay_revenue', [...$input, 'as_of' => '2026-12-02T11:00:00.000001Z']);
        $this->assertSame(['0', 0, '0.000'], [$early['summary']['net_sales_amount'], $early['summary']['orders_count'], $early['summary']['net_sold_qty']]);
        $this->assertSame([$expectedAmount, $expectedOrders, $expectedQuantity], [$late['summary']['net_sales_amount'], $late['summary']['orders_count'], $late['summary']['net_sold_qty']]);
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }
}
