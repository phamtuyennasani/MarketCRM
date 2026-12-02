<?php

namespace Tests\Concurrency\Core\StockCounts;

use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\Lot;
use App\Models\NotificationEvent;
use App\Models\PurchasePlan;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Core\StockCounts\StockCountTestCase;

class StockCountConcurrencyTest extends StockCountTestCase
{
    public static function saleOrders(): array
    {
        return ['sale owns Site before Begin' => ['sale_then_begin', true], 'Begin owns Site before sale' => ['begin_then_sale', false]];
    }

    #[DataProvider('saleOrders')]
    public function test_sale_and_begin_capture_one_serializable_book_and_frozen_source_manifest(string $scenario, bool $saleWins): void
    {
        $this->stock(['10']);
        $saleInput = $this->confirmed($this->input('1'));
        $outcomes = $this->race($scenario, ['sale_input' => $saleInput]);
        $count = StockCount::query()->sole();
        $this->assertSame('DRAFT', $count->status);
        $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shift)->status);
        $this->assertSame(2, $count->lines()->count());
        $this->assertSame(app(Clock::class)->now()->format('Y-m-d H:i:s.u'), $count->cutoff_at->format('Y-m-d H:i:s.u'));
        if ($saleWins) {
            $this->assertSame('POSTED', $outcomes['a']['result']['status']);
            $this->assertSame('DRAFT', $outcomes['b']['result']['status']);
            $this->assertSame('9.000', $outcomes['b']['site_read']['qty']);
            $this->assertSame(1, $outcomes['b']['site_read']['sales']);
            $this->assertSame('9.000', $count->cutoff_total_qty);
            $this->assertSame('1.000', $count->cutoff_sales_qty);
            $this->assertSame('15000', $count->cutoff_sales_amount);
            $this->assertSame(1, $count->cutoff_totals['sales_count']);
            $this->assertContains(Sale::query()->sole()->id, array_column($count->source_manifest, 'source_id'));
            $this->assertSame('9.000', $this->countLine($count)->book_qty);
            $this->committed('race-count-'.$scenario.'-a');
            $this->committed('race-count-'.$scenario.'-b');
        } else {
            $this->assertSame('DRAFT', $outcomes['a']['result']['status']);
            $this->assertSame('SHIFT_COUNTING', $outcomes['b']['error_code']);
            $this->assertSame(409, $outcomes['b']['status']);
            $this->assertSame('COUNTING', $outcomes['b']['site_read']['shift_status']);
            $this->assertSame('DRAFT', $outcomes['b']['site_read']['count_status']);
            $this->assertSame('10.000', $count->cutoff_total_qty);
            $this->assertSame('0.000', $count->cutoff_sales_qty);
            $this->assertSame('0', $count->cutoff_sales_amount);
            $this->assertSame(0, $count->cutoff_totals['sales_count']);
            $this->assertNotContains('SALE', array_column($count->source_manifest, 'type'));
            $this->assertDatabaseCount('sales', 0);
            $this->assertDatabaseCount('sale_items', 0);
            $this->assertSame('10.000', $this->countLine($count)->book_qty);
            $this->committed('race-count-'.$scenario.'-a');
            $this->rolledBack('race-count-'.$scenario.'-b');
        }
        $this->assertSame($saleWins ? '9.000' : '10.000', StockBalance::query()->sum('qty'));
        $this->reconciles();
    }

    public static function receiveOrders(): array
    {
        return ['receive owns Site before Begin' => ['receive_then_begin', true], 'Begin owns Site before receipt' => ['begin_then_receive', false]];
    }

    #[DataProvider('receiveOrders')]
    public function test_actual_receiving_and_begin_capture_committed_incoming_stock_or_reject_receiving_in_counting(string $scenario, bool $receiveWins): void
    {
        $this->stock(['10']);
        $plan = $this->sentPlan();
        $line = $plan->lines()->sole();
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'version' => $plan->version,
            'lines' => [['purchase_plan_line_id' => $line->id, 'accepted_qty' => '4']], 'attachment_ids' => []];
        $outcomes = $this->race($scenario, ['plan_id' => $plan->id, 'receive_input' => $input]);
        $count = StockCount::query()->sole();
        $this->assertSame('DRAFT', $count->status);
        $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shift)->status);
        if ($receiveWins) {
            $receipt = GoodsReceipt::query()->sole();
            $lot = Lot::query()->where('origin_type', 'SUPPLIER_RECEIPT')->sole();
            $this->assertSame('POSTED', $outcomes['a']['result']['status']);
            $this->assertSame(1, $outcomes['b']['site_read']['receipts']);
            $this->assertSame('14.000', $outcomes['b']['site_read']['qty']);
            $this->assertSame('14.000', $count->cutoff_total_qty);
            $this->assertSame('4.000', $count->lines()->where('lot_id', $lot->id)->where('condition', 'SELLABLE')->sole()->book_qty);
            $this->assertSame('0.000', $count->lines()->where('lot_id', $lot->id)->where('condition', 'HOLD')->sole()->book_qty);
            $this->assertSame(4, $count->lines()->count());
            $this->assertContains($receipt->id, array_column($count->source_manifest, 'source_id'));
            $this->assertSame('4.000', $count->cutoff_totals['movements']['SUPPLIER_RECEIPT']);
            $this->assertSame('4.000', $line->fresh()->received_qty);
            $this->assertSame('RECEIVED', $plan->fresh()->status);
            $this->assertSame(3, $plan->fresh()->version);
            $this->committed('race-count-'.$scenario.'-a');
            $this->committed('race-count-'.$scenario.'-b');
        } else {
            $this->assertSame('SHIFT_CHANGED', $outcomes['b']['error_code']);
            $this->assertSame(409, $outcomes['b']['status']);
            $this->assertSame('COUNTING', $outcomes['b']['site_read']['shift_status']);
            $this->assertSame(0, $outcomes['b']['site_read']['receipts']);
            $this->assertSame('10.000', $count->cutoff_total_qty);
            $this->assertSame(2, $count->lines()->count());
            $this->assertSame('0.000', $line->fresh()->received_qty);
            $this->assertSame('SENT', $plan->fresh()->status);
            $this->assertSame(2, $plan->fresh()->version);
            $this->assertNotContains('SUPPLIER_RECEIPT', array_column($count->source_manifest, 'type'));
            $this->assertDatabaseCount('goods_receipts', 0);
            $this->assertDatabaseCount('goods_receipt_lines', 0);
            $this->assertDatabaseCount('lots', 1);
            $this->assertSame(0, NotificationEvent::query()->where('type', 'purchase-plan.completed')->count());
            $this->committed('race-count-'.$scenario.'-a');
            $this->rolledBack('race-count-'.$scenario.'-b');
        }
        $this->assertSame($receiveWins ? '14.000' : '10.000', StockBalance::query()->sum('qty'));
        $this->reconciles();
    }

    public function test_two_close_keys_wait_on_one_site_and_create_one_snapshot_waste_adjustment_and_outbox(): void
    {
        $this->stock(['10']);
        $count = $this->beginCount();
        $count = $this->approveCount($this->saveCount($count, [$this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '8', 'new_waste_qty' => '1']]));
        $approvedVersion = $count->approved_version;
        $outcomes = $this->race('two_close_keys', ['close_input' => $this->closeInput($count)]);
        $this->assertSame('APPROVED', $outcomes['a']['initial']['count_status']);
        $this->assertSame('COUNTING', $outcomes['a']['initial']['shift_status']);
        $this->assertSame('CLOSED', $outcomes['a']['result']['status']);
        $this->assertSame('SHIFT_CHANGED', $outcomes['b']['error_code']);
        $this->assertSame(409, $outcomes['b']['status']);
        $this->assertSame('CLOSED', $outcomes['b']['site_read']['shift_status']);
        $this->assertSame('POSTED', $outcomes['b']['site_read']['count_status']);
        $this->assertSame(1, $outcomes['b']['site_read']['snapshots']);
        $this->assertSame('8.000', $outcomes['b']['site_read']['qty']);
        $this->assertSame('CLOSED', Shift::query()->findOrFail($this->shift)->status);
        $this->assertSame('POSTED', $count->fresh()->status);
        $this->assertSame($approvedVersion + 1, $count->fresh()->version);
        $this->assertSame($approvedVersion, $count->fresh()->approved_version);
        $snapshot = ShiftCloseSnapshot::query()->sole();
        $this->assertSame($outcomes['a']['result']['document_id'], $snapshot->id);
        $this->assertSame('10.000', $snapshot->cutoff_total_qty);
        $this->assertSame('8.000', $snapshot->actual_total_qty);
        $this->assertSame('1.000', $snapshot->new_waste_total_qty);
        $this->assertSame('-1.000', $snapshot->adjustment_total_qty);
        $this->assertCount(2, $snapshot->close_event_ids);
        $this->assertDatabaseCount('waste_documents', 1);
        $this->assertDatabaseCount('waste_document_lines', 1);
        $this->assertDatabaseCount('inventory_adjustments', 1);
        $this->assertDatabaseCount('inventory_adjustment_lines', 1);
        $this->assertSame(1, StockEvent::query()->where('source_document_type', 'STOCK_COUNT_WASTE')->count());
        $this->assertSame(1, StockEvent::query()->where('source_document_type', 'STOCK_COUNT_ADJUSTMENT')->count());
        $this->assertSame('-1.000', StockMovement::query()->where('event_type', 'WASTE')->sole()->qty_delta);
        $this->assertSame('-1.000', StockMovement::query()->where('event_type', 'COUNT_ADJUSTMENT')->sole()->qty_delta);
        $this->assertSame(1, NotificationEvent::query()->where('type', 'shift.closed')->count());
        $this->assertSame('8.000', StockBalance::query()->sum('qty'));
        $this->committed('race-count-two_close_keys-a');
        $this->rolledBack('race-count-two_close_keys-b');
        $this->reconciles();
    }

    private function race(string $scenario, array $parameters): array
    {
        $outcomes = (new StockCountProcessHarness)->run($scenario, ['actor_id' => $this->actor->id, 'site_id' => $this->site->id,
            'shift_id' => $this->shift, 'location_id' => StockLocation::query()->where('site_id', $this->site->id)->sole()->id,
            'begin_input' => ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'version' => Shift::query()->findOrFail($this->shift)->version], ...$parameters]);
        $this->assertNotSame($outcomes['a']['connection_id'], $outcomes['b']['connection_id']);
        $this->assertNotSame($outcomes['a']['process_id'], $outcomes['b']['process_id']);
        $this->assertSame($outcomes['b']['connection_id'], $outcomes['a']['contention']['connection_id']);
        $this->assertContains($outcomes['a']['contention']['wait_kind'], ['site-foreign-key', 'site-select']);
        $this->assertStringContainsString('sites', $outcomes['a']['initial']['sql']);
        $this->assertStringContainsString('for update', $outcomes['a']['initial']['sql']);
        $this->assertContains($this->site->id, $outcomes['a']['initial']['bindings']);
        $this->assertStringContainsString('sites', $outcomes['b']['site_read']['sql']);
        $this->assertStringContainsString('for update', $outcomes['b']['site_read']['sql']);
        foreach ($outcomes as $outcome) {
            $this->assertSame(config('crm.schema_profile'), $outcome['schema_profile']);
            $this->assertSame(app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'), $outcome['clock_now']);
            $this->assertSame('READ-COMMITTED', $outcome['isolation']);
            $this->assertSame(0, $outcome['transaction_level']);
        }

        return $outcomes;
    }

    private function sentPlan(): PurchasePlan
    {
        $saved = app(PurchasePlanCommands::class)->save($this->actor, 'race-receive-plan-save', ['site_id' => $this->site->id,
            'code' => 'RACE-COUNT-PLAN', 'supplier_id' => Supplier::factory()->create()->id, 'expected_date' => '2026-12-02',
            'lines' => [['product_id' => $this->product->id, 'planned_qty' => '4']]]);
        app(PurchasePlanCommands::class)->send($this->actor, $saved['document_id'], 'race-receive-plan-send', ['site_id' => $this->site->id, 'version' => $saved['version']]);

        return PurchasePlan::query()->findOrFail($saved['document_id']);
    }

    private function committed(string $key): void
    {
        $this->assertSame(1, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame(2, AuditLog::query()->where('request_key', $key)->count());
    }

    private function rolledBack(string $key): void
    {
        $this->assertSame(0, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame(0, AuditLog::query()->where('request_key', $key)->count());
    }

    private function reconciles(): void
    {
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
        $this->assertStringContainsString('Kho khớp sổ', Artisan::output());
    }
}
