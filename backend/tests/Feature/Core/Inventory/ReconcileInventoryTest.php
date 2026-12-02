<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Modules\Inventory\Actions\PostStockEvent;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;

class ReconcileInventoryTest extends InventoryPostingTestCase
{
    public function test_matching_ledger_returns_success_and_preserves_the_original_data(): void
    {
        $fixture = $this->postedFixture();
        $before = StockBalance::sole()->getRawOriginal();
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
        $this->assertStringContainsString('Kho khớp sổ', Artisan::output());
        $this->assertSame($before, StockBalance::sole()->getRawOriginal());
        $this->assertSame('5.000', StockMovement::sole()->qty_delta);
        $this->assertFalse(DB::connection('mysql_report')->getPdo()->inTransaction());
        $this->assertSame($fixture['location']->id, StockBalance::sole()->location_id);
    }

    public function test_quantity_mismatch_returns_nonzero_with_key_and_exact_values_without_repairing_data(): void
    {
        $fixture = $this->postedFixture();
        StockBalance::sole()->update(['qty' => '4.875']);
        $before = StockBalance::sole()->getRawOriginal();
        $this->assertSame(1, Artisan::call('crm:reconcile-inventory'));
        $output = Artisan::output();
        foreach ([$fixture['location']->id, $fixture['lot']->id, 'SELLABLE', '5.000', '4.875', 'QUANTITY_MISMATCH'] as $value) {
            $this->assertStringContainsString($value, $output);
        }
        $this->assertSame($before, StockBalance::sole()->getRawOriginal());
        $this->assertSame('5.000', StockMovement::sole()->qty_delta);
    }

    public function test_union_detects_missing_rows_even_when_both_numeric_quantities_are_zero(): void
    {
        $fixture = $this->postedFixture();
        $fixture['site']->update(['opening_status' => 'READY_TO_OPERATE']);
        $shift = Shift::factory()->create(['site_id' => $fixture['site']->id]);
        $line = [...$fixture['lines'][0], 'qty_delta' => '-5.000', 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id];
        $id = $this->registerFixture([$fixture['site']->id], [$line]);
        DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'ADJUSTMENT', 'FIXTURE', $id, 'empty-balance', [$line]));
        $this->assertSame('0.000', StockBalance::sole()->qty);
        StockBalance::sole()->delete();
        StockBalance::factory()->create(['location_id' => $fixture['location']->id, 'lot_id' => $fixture['lot']->id, 'condition' => 'HOLD', 'qty' => '0.000']);
        $this->assertSame(1, Artisan::call('crm:reconcile-inventory'));
        $output = Artisan::output();
        $this->assertStringContainsString('2 sai lệch', $output);
        $this->assertStringContainsString('MISSING_BALANCE', $output);
        $this->assertStringContainsString('MISSING_LEDGER', $output);
        $this->assertStringContainsString('0.000', $output);
        $this->assertSame(1, StockBalance::count());
        $this->assertSame('HOLD', StockBalance::sole()->condition);
        $this->assertSame(2, StockMovement::count());
    }

    public function test_report_uses_read_only_repeatable_snapshot_while_default_connection_remains_read_committed(): void
    {
        $this->postedFixture();
        $balance = StockBalance::sole();
        $report = DB::connection('mysql_report');
        $observed = false;
        $readOnlyRejected = false;
        Event::listen(QueryExecuted::class, function (QueryExecuted $query) use ($report, $balance, &$observed, &$readOnlyRejected): void {
            if ($observed || $query->connectionName !== 'mysql_report' || ! str_contains($query->sql, 'stock_keys')) {
                return;
            }
            $observed = true;
            $this->assertTrue($report->getPdo()->inTransaction());
            $this->assertSame('REPEATABLE-READ', $report->selectOne('SELECT @@transaction_isolation AS isolation_level')->isolation_level);
            try {
                $report->table('stock_balances')->where('id', $balance->id)->update(['qty' => '3.000']);
            } catch (QueryException $exception) {
                $readOnlyRejected = true;
                $this->assertSame(1792, (int) $exception->errorInfo[1]);
            }
            DB::table('stock_balances')->where('id', $balance->id)->update(['qty' => '4.000']);
            $this->assertSame('5.000', $report->table('stock_balances')->where('id', $balance->id)->value('qty'));
            $this->assertSame('4.000', DB::table('stock_balances')->where('id', $balance->id)->value('qty'));
        });
        try {
            $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
        } finally {
            Event::forget(QueryExecuted::class);
        }
        $this->assertTrue($observed);
        $this->assertTrue($readOnlyRejected);
        $this->assertSame('4.000', StockBalance::sole()->qty);
        $this->assertSame('READ-COMMITTED', DB::selectOne('SELECT @@transaction_isolation AS isolation_level')->isolation_level);
        $this->assertFalse($report->getPdo()->inTransaction());
        $this->assertSame(0, $report->transactionLevel());
        // The subsequent snapshot sees the independently committed change.
        $this->assertSame(1, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_read_exception_releases_snapshot_and_leaves_database_unchanged(): void
    {
        $this->postedFixture();
        $before = StockBalance::sole()->getRawOriginal();
        Event::listen(QueryExecuted::class, function (QueryExecuted $query): void {
            if ($query->connectionName === 'mysql_report' && str_contains($query->sql, 'stock_keys')) {
                throw new RuntimeException('Injected report failure.');
            }
        });
        try {
            Artisan::call('crm:reconcile-inventory');
            $this->fail('Reporting exceptions must reach the command caller.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected report failure.', $exception->getMessage());
        } finally {
            Event::forget(QueryExecuted::class);
        }
        $this->assertFalse(DB::connection('mysql_report')->getPdo()->inTransaction());
        $this->assertSame(0, DB::connection('mysql_report')->transactionLevel());
        $this->assertSame($before, StockBalance::sole()->getRawOriginal());
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    private function postedFixture(): array
    {
        $fixture = $this->openingFixture(['SELLABLE' => '5.000']);
        DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'OPENING', 'OPENING', $fixture['source']->id, 'reconcile-opening', $fixture['lines']));

        return $fixture;
    }
}
