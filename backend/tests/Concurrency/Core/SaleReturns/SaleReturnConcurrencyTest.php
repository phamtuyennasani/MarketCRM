<?php

namespace Tests\Concurrency\Core\SaleReturns;

use App\Models\AuditLog;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Modules\Sales\Actions\PreviewSalePriceCorrection;
use App\Modules\Sales\Services\SaleCorrectionState;
use App\Support\Clock\Clock;
use App\Support\Decimal\Quantity;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Core\SaleReturns\SaleReturnTestCase;

class SaleReturnConcurrencyTest extends SaleReturnTestCase
{
    /** @return array<string, array{string, bool}> */
    public static function voidOrders(): array
    {
        return ['VOID owns Site first' => ['void_then_return', true], 'Return owns Site first' => ['return_then_void', false]];
    }

    #[DataProvider('voidOrders')]
    public function test_ac46_void_and_return_serialize_on_site_and_only_one_document_can_post(string $scenario, bool $voidWins): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $original = $sale->getAttributes();
        $outcomes = $this->race($scenario, $sale);
        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertSame($voidWins ? 'SALE_ALREADY_REVERSED' : 'SALE_HAS_RETURNS', $outcomes['b']['error_code']);
        $this->assertSame(409, $outcomes['b']['status']);
        $this->assertSame($voidWins ? 1 : 0, SaleCorrection::query()->where('type', 'VOID')->count());
        $this->assertSame($voidWins ? 0 : 1, SaleReturn::query()->count());
        $this->assertSame($voidWins ? '10.000' : '2.000', StockBalance::query()->sum('qty'));
        $this->assertSame($voidWins ? '10.000' : '0.000', Quantity::of((string) StockMovement::query()->where('event_type', 'SALE_VOID')->sum('qty_delta'))->toString());
        $this->assertSame($voidWins ? '0.000' : '2.000', Quantity::of((string) StockMovement::query()->where('event_type', 'SALE_RETURN')->sum('qty_delta'))->toString());
        $this->assertSame($voidWins, app(SaleCorrectionState::class)->read($sale)['is_voided']);
        $this->assertSame($original, $sale->fresh()->getAttributes());
        $this->committed($scenario, 'a');
        $this->rolledBack($scenario, 'b');
        $this->reconciles();
    }

    public function test_two_returns_compete_for_the_last_quantity_and_loser_leaves_no_claim_audit_or_ledger(): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $this->receive($sale, [['sale_item_id' => $sale->items()->sole()->id, 'qty' => '8', 'disposition' => 'SELLABLE']], 'return-before-race');
        $events = StockEvent::query()->count();
        $outcomes = $this->race('two_returns', $sale);
        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('RETURN_QTY_EXCEEDED', $outcomes['b']['error_code']);
        $this->assertSame(1, $outcomes['a']['initial']['returns']);
        $this->assertSame(2, $outcomes['b']['site_read']['returns']);
        $this->assertSame('10.000', $outcomes['b']['site_read']['qty']);
        $this->assertDatabaseCount('sale_returns', 2);
        $this->assertDatabaseCount('sale_return_lines', 2);
        $this->assertSame('10.000', SaleReturn::query()->sum('total_qty'));
        $this->assertSame('100', SaleReturn::query()->sum('total_effective_amount'));
        $this->assertSame('10.000', StockBalance::query()->sum('qty'));
        $this->assertSame('0.000', app(SaleCorrectionState::class)->read($sale)['remaining_qty']);
        $this->assertSame($events + 1, StockEvent::query()->count());
        $this->assertSame(2, StockEvent::query()->where('type', 'SALE_RETURN')->count());
        $this->committed('two_returns', 'a');
        $this->rolledBack('two_returns', 'b');
        $this->reconciles();
    }

    /** @return array<string, array{string, bool}> */
    public static function priceReturnOrders(): array
    {
        return ['PRICE owns Site first' => ['price_then_return', true], 'Return owns Site first' => ['return_then_price', false]];
    }

    #[DataProvider('priceReturnOrders')]
    public function test_price_and_return_serialize_and_the_later_old_preview_cannot_change_money_silently(string $scenario, bool $priceWins): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $events = StockEvent::query()->count();
        $outcomes = $this->race($scenario, $sale);
        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('SALE_CORRECTION_CHANGED', $outcomes['b']['error_code']);
        $this->assertSame(409, $outcomes['b']['status']);
        $this->assertSame($priceWins ? 1 : 0, SaleCorrection::query()->where('type', 'PRICE')->count());
        $this->assertSame($priceWins ? 0 : 1, SaleReturn::query()->count());
        $this->assertSame($priceWins ? '0.000' : '2.000', StockBalance::query()->sum('qty'));
        $this->assertSame($priceWins ? '120' : '80', app(SaleCorrectionState::class)->read($sale)['remaining_amount']);
        $this->assertSame($events + ($priceWins ? 0 : 1), StockEvent::query()->count());
        $this->assertSame('100', $sale->fresh()->total_amount);
        $this->assertSame('10.000', $sale->fresh()->total_qty);
        $this->committed($scenario, 'a');
        $this->rolledBack($scenario, 'b');
        $this->reconciles();
    }

    /** @return array<string, array{string, bool}> */
    public static function returnBeginOrders(): array
    {
        return ['Return owns Site first' => ['return_then_begin', true], 'Begin owns Site first' => ['begin_then_return', false]];
    }

    #[DataProvider('returnBeginOrders')]
    public function test_return_and_begin_freeze_exact_stock_net_revenue_and_source_manifest_or_reject_new_return(string $scenario, bool $returnWins): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $outcomes = $this->race($scenario, $sale);
        $count = StockCount::query()->sole();
        $this->assertSame('DRAFT', $count->status);
        $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shift)->status);
        $this->assertSame($returnWins ? '2.000' : '0.000', $count->cutoff_total_qty);
        $this->assertSame($returnWins ? '2.000' : '0.000', $this->countLine($count)->book_qty);
        $this->assertSame('10.000', $count->cutoff_sales_qty);
        $this->assertSame('100', $count->cutoff_sales_amount);
        $this->assertSame($returnWins ? '80' : '100', $count->cutoff_totals['revenue_totals']['net_sales_amount']);
        $this->assertSame($returnWins ? '2.000' : '0.000', $count->cutoff_totals['revenue_totals']['return_qty']);
        $manifest = $count->cutoff_totals['revenue_source_manifest'];
        $this->assertSame($sale->id, collect($manifest)->where('type', 'SALE')->sole()['id']);
        if ($returnWins) {
            $return = SaleReturn::query()->sole();
            $this->assertSame('POSTED', $outcomes['a']['result']['status']);
            $this->assertSame('DRAFT', $outcomes['b']['result']['status']);
            $this->assertSame(1, $outcomes['b']['site_read']['returns']);
            $this->assertSame('2.000', $outcomes['b']['site_read']['qty']);
            $this->assertSame($return->id, collect($manifest)->where('type', 'RETURN')->sole()['id']);
            $this->assertContains($return->id, array_column($count->source_manifest, 'source_id'));
            $this->committed($scenario, 'b');
        } else {
            $this->assertSame('DRAFT', $outcomes['a']['result']['status']);
            $this->assertSame('SHIFT_COUNTING', $outcomes['b']['error_code']);
            $this->assertSame('COUNTING', $outcomes['b']['site_read']['shift_status']);
            $this->assertNotContains('RETURN', array_column($manifest, 'type'));
            $this->assertNotContains('SALE_RETURN', array_column($count->source_manifest, 'type'));
            $this->assertDatabaseCount('sale_returns', 0);
            $this->assertDatabaseCount('sale_return_lines', 0);
            $this->rolledBack($scenario, 'b');
        }
        $this->assertSame($returnWins ? '2.000' : '0.000', StockBalance::query()->sum('qty'));
        $this->committed($scenario, 'a');
        $this->reconciles();
    }

    /** @return array<string, array{string, bool}> */
    public static function priceBeginOrders(): array
    {
        return ['PRICE owns Site first' => ['price_then_begin', true], 'Begin owns Site first' => ['begin_then_price', false]];
    }

    #[DataProvider('priceBeginOrders')]
    public function test_price_without_stock_event_still_serializes_with_begin_and_has_one_frozen_revenue_basis(string $scenario, bool $priceWins): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $events = StockEvent::query()->count();
        $outcomes = $this->race($scenario, $sale);
        $count = StockCount::query()->sole();
        $this->assertSame('DRAFT', $count->status);
        $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shift)->status);
        $this->assertSame('0.000', $count->cutoff_total_qty);
        $this->assertSame('10.000', $count->cutoff_sales_qty);
        $this->assertSame('100', $count->cutoff_sales_amount);
        $this->assertSame($priceWins ? '120' : '100', $count->cutoff_totals['revenue_totals']['net_sales_amount']);
        $this->assertSame($priceWins ? '20' : '0', $count->cutoff_totals['revenue_totals']['price_correction_delta']);
        $manifest = $count->cutoff_totals['revenue_source_manifest'];
        $this->assertSame($sale->id, collect($manifest)->where('type', 'SALE')->sole()['id']);
        $this->assertNotContains('PRICE', array_column($count->source_manifest, 'type'));
        if ($priceWins) {
            $price = SaleCorrection::query()->where('type', 'PRICE')->sole();
            $this->assertSame($price->id, collect($manifest)->where('type', 'PRICE')->sole()['id']);
            $this->assertSame('POSTED', $outcomes['a']['result']['status']);
            $this->assertSame('DRAFT', $outcomes['b']['result']['status']);
            $this->assertSame(1, $outcomes['b']['site_read']['corrections']);
            $this->committed($scenario, 'b');
        } else {
            $this->assertSame('SHIFT_COUNTING', $outcomes['b']['error_code']);
            $this->assertSame('COUNTING', $outcomes['b']['site_read']['shift_status']);
            $this->assertNotContains('PRICE', array_column($manifest, 'type'));
            $this->assertDatabaseCount('sale_corrections', 0);
            $this->assertDatabaseCount('sale_correction_lines', 0);
            $this->rolledBack($scenario, 'b');
        }
        $this->assertSame($events, StockEvent::query()->count());
        $this->assertSame('0.000', StockBalance::query()->sum('qty'));
        $this->assertSame('100', $sale->fresh()->total_amount);
        $this->committed($scenario, 'a');
        $this->reconciles();
    }

    /** @return array<string, mixed> */
    private function race(string $scenario, Sale $sale): array
    {
        $priceInput = $this->priceInput($sale, '12');
        $priceInput += ['confirmed_price_change' => true,
            'preview_token' => app(PreviewSalePriceCorrection::class)->handle($this->actor, $sale->id, $priceInput)['preview_token']];
        $outcomes = (new SaleReturnProcessHarness)->run($scenario, ['actor_id' => $this->actor->id, 'site_id' => $this->site->id,
            'sale_id' => $sale->id, 'shift_id' => $this->shift, 'location_id' => StockLocation::query()->where('site_id', $this->site->id)->sole()->id,
            'return_input' => $this->confirmedReturn($sale, $this->returnInput($sale)), 'void_input' => $this->voidInput($sale), 'price_input' => $priceInput,
            'begin_input' => ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'version' => Shift::query()->findOrFail($this->shift)->version]]);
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

    private function committed(string $scenario, string $role): void
    {
        $key = 'race-sale-return-'.$scenario.'-'.$role;
        $this->assertSame(1, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame(2, AuditLog::query()->where('request_key', $key)->count());
    }

    private function rolledBack(string $scenario, string $role): void
    {
        $key = 'race-sale-return-'.$scenario.'-'.$role;
        $this->assertSame(0, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame(0, AuditLog::query()->where('request_key', $key)->count());
    }

    private function reconciles(): void
    {
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
        $this->assertStringContainsString('Kho khớp sổ', Artisan::output());
    }
}
