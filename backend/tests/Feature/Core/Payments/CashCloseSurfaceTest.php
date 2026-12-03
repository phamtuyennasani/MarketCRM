<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Payments;

use App\Models\Shift;
use App\Modules\Payments\NullShiftCashLifecycle;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Process\Process;
use Tests\Feature\Core\StockCounts\StockCountTestCase;

final class CashCloseSurfaceTest extends StockCountTestCase
{
    public function test_real_core_boot_omits_b17_routes_and_notifications_and_direct_reads_stop_before_any_sql(): void
    {
        $process = new Process([PHP_BINARY, 'tests/Support/Payments/CoreCashCloseSurfaceFixture.php'], dirname(__DIR__, 4),
            ['CRM_SCHEMA_PROFILE' => 'core', 'CRM_PAYMENTS_ENABLED' => 'false'], timeout: 30);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('core', $result['profile']);
        $this->assertSame([], $result['routes']);
        $this->assertSame([], $result['queries']);
        $this->assertSame(array_fill(0, 9, 'PAYMENTS_MODULE_UNAVAILABLE'), $result['codes']);
        $this->assertSame(NullShiftCashLifecycle::class, $result['bridge']);
        $this->assertSame([false, false, false, false], $result['notifications']);
    }

    public function test_stock_only_count_and_crm_cycle_stays_on_core_tables_and_closes_without_cash_count_identity(): void
    {
        $moneyQueries = [];
        DB::listen(static function (QueryExecuted $event) use (&$moneyQueries): void {
            if (preg_match('/\b(cash_\w+|customer_site_accounts|customer_financial_provenance|receivable\w*|opening_receivables|site_payment_settings|refund_\w+|return_financial_resolutions|settlement_\w+|payment_receipts|sale_settlement_snapshots)\b/i', $event->sql)) {
                $moneyQueries[] = $event->sql;
            }
        });
        try {
            $this->stock();
            $count = $this->approveCount($this->saveCount($this->beginCount()));
            $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
            $this->get('/crm/stock-counts/'.$count->id)->assertOk()->assertDontSee('Đối chiếu quỹ và chốt cùng kho');
            $this->closeCount($count);
            $this->assertSame(['STOCK_ONLY', 'CLOSED'], [Shift::query()->whereKey($this->shift)->firstOrFail()->operating_mode,
                Shift::query()->whereKey($this->shift)->firstOrFail()->status]);
        } finally {
            Event::forget(QueryExecuted::class);
        }
        if (config('crm.schema_profile') === 'core') {
            $this->assertSame([], $moneyQueries, 'Core STOCK_ONLY begin/read/close must not issue financial-table SQL.');
            foreach (['/crm/cash-counts', '/crm/cash-handovers', '/crm/cash-fund-movements'] as $url) {
                $this->get($url)->assertNotFound();
            }
            foreach (['/api/v1/cash-counts', '/api/v1/cash-handovers', '/api/v1/cash-fund-movements'] as $url) {
                $this->getJson($url)->assertNotFound();
            }
        } else {
            $this->assertDatabaseCount('cash_counts', 0);
            $this->assertDatabaseCount('cash_handovers', 0);
            $this->assertDatabaseCount('cash_fund_movements', 0);
        }
    }
}
