<?php

namespace Tests\Feature\Core\SaleReturns;

use App\Models\Permission;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\SaleCorrectionLine;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockMovement;
use App\Models\WasteDocument;
use App\Models\WasteDocumentLine;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Inventory\Actions\PostWaste;
use App\Modules\Sales\Actions\AdjustSalePrice;
use App\Modules\Sales\Actions\PreviewSalePriceCorrection;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Sales\Actions\VoidSale;
use App\Modules\Sales\Services\SaleCorrectionState;
use App\Modules\Sales\Services\SaleRevenueSnapshot;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\RequestResultLookup;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Unit\Shared\FrozenClock;

class CommandsTest extends SaleReturnTestCase
{
    public function test_ac60_void_restores_original_lots_once_and_derived_sales_excludes_void_without_rewriting_original_sale(): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $original = $sale->getAttributes();
        $input = $this->voidInput($sale);
        $result = app(VoidSale::class)->handle($this->actor, $sale->id, 'void-first', $input);
        $this->assertResult($result, app(VoidSale::class)->handle($this->actor, $sale->id, 'void-first', $input));
        $this->assertSame('10.000', StockBalance::query()->sum('qty'));
        $this->assertSame('-10.000', StockMovement::query()->where('event_type', 'SALE')->sum('qty_delta'));
        $this->assertSame('10.000', StockMovement::query()->where('event_type', 'SALE_VOID')->sum('qty_delta'));
        $this->assertSame($original, $sale->fresh()->getAttributes());
        $this->assertDatabaseCount('sale_corrections', 1);
        $this->assertTrue(app(SaleCorrectionState::class)->read($sale)['is_voided']);
        $totals = $this->revenue();
        $this->assertSame(1, $totals['raw_sales_count']);
        $this->assertSame(0, $totals['valid_sales_count']);
        $this->assertSame('0.000', $totals['valid_sales_qty']);
        $this->assertSame('0', $totals['net_sales_amount']);
        $this->domain('SALE_ALREADY_REVERSED', fn () => $this->voidSale($sale, 'void-other'));
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_void_after_price_reverses_effective_revenue_and_preserves_both_original_and_price_history(): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $price = $this->reprice($sale, '12');
        $this->assertSame('20', $price['total_revenue_delta']);
        $void = $this->voidSale($sale);
        $this->assertSame('-120', $void['total_revenue_delta']);
        $this->assertSame('100', $void['base_void_amount']);
        $this->assertSame('120', $void['effective_void_amount']);
        $this->assertSame('-20', $void['linked_void_delta']);
        $this->assertSame('100', $sale->fresh()->total_amount);
        $this->assertSame('0', $this->revenue()['net_sales_amount']);
        $this->assertDatabaseCount('sale_corrections', 2);
        $this->assertSame('10.000', StockBalance::query()->sum('qty'));
    }

    public function test_ac45_partial_return_blocks_full_void_and_caps_all_future_fragments(): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $item = $sale->items()->sole();
        $this->receive($sale);
        $this->domain('SALE_HAS_RETURNS', fn () => $this->voidSale($sale));
        $this->domain('RETURN_QTY_EXCEEDED', fn () => $this->receive($sale, [['sale_item_id' => $item->id, 'qty' => '9', 'disposition' => 'SELLABLE']], 'return-too-much'));
        $this->receive($sale, [['sale_item_id' => $item->id, 'qty' => '8', 'disposition' => 'SELLABLE']], 'return-rest');
        $this->assertSame('10.000', StockBalance::query()->sum('qty'));
        $this->assertSame('100', SaleReturn::query()->sum('total_original_amount'));
        $this->assertSame('0', $this->revenue()['net_sales_amount']);
        $this->assertDatabaseCount('sale_corrections', 0);
        $this->assertSame(0, RequestResult::query()->where('request_key', 'return-too-much')->count());
    }

    public function test_ac43_return_to_hold_when_stock_is_zero_then_separate_waste_decreases_hold_exactly_once(): void
    {
        $this->stock(['2']);
        $sale = $this->sale('2');
        $item = $sale->items()->sole();
        $result = $this->receive($sale, [['sale_item_id' => $item->id, 'qty' => '2', 'disposition' => 'HOLD']]);
        $this->assertSame('PENDING_REVIEW', $result['financial_status']);
        $this->assertSame('0.000', StockBalance::query()->where('condition', 'SELLABLE')->sum('qty'));
        $this->assertSame('2.000', StockBalance::query()->where('condition', 'HOLD')->sum('qty'));
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        app(PostWaste::class)->handle($this->actor, 'later-waste', ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'lines' => [['lot_id' => $item->lot_id, 'condition' => 'HOLD', 'qty' => '2', 'reason_id' => $reason->id]]]);
        $this->assertSame('0.000', StockBalance::query()->sum('qty'));
        $this->assertSame(1, StockEvent::query()->where('type', 'WASTE')->count());
        $this->assertSame('PENDING_REVIEW', SaleReturn::query()->sole()->financial_status);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_mixed_dispositions_of_one_original_item_receive_then_destroy_only_the_destroy_fragment_atomically(): void
    {
        $this->stock(['3']);
        $sale = $this->sale('3');
        $item = $sale->items()->sole();
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $lines = [['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'DESTROY', 'waste_reason_id' => $reason->id],
            ['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'HOLD'], ['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'SELLABLE']];
        $result = $this->receive($sale, $lines);
        $this->assertSame('3.000', $result['total_qty']);
        $this->assertSame('30', $result['total_effective_amount']);
        $this->assertSame(['SELLABLE', 'HOLD', 'DESTROY'], SaleReturnLine::query()->orderBy('line_no')->pluck('disposition')->all());
        $this->assertSame('1.000', StockBalance::query()->where('condition', 'SELLABLE')->sum('qty'));
        $this->assertSame('1.000', StockBalance::query()->where('condition', 'HOLD')->sum('qty'));
        $this->assertSame('1.000', WasteDocument::query()->sole()->total_qty);
        $this->assertSame('-1.000', StockMovement::query()->where('event_type', 'WASTE')->sum('qty_delta'));
        $this->assertSame('3.000', StockMovement::query()->where('event_type', 'SALE_RETURN')->sum('qty_delta'));
        $this->assertSame('0', $this->revenue()['net_sales_amount']);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_destroy_fragments_from_two_price_groups_of_same_lot_keep_their_distinct_waste_reasons_and_balance_chain(): void
    {
        $this->stock(['4']);
        $input = $this->input('2');
        $input['groups'] = [['product_id' => $this->product->id, 'total_qty' => '2', 'unit_price' => '10'],
            ['product_id' => $this->product->id, 'total_qty' => '2', 'unit_price' => '20']];
        $sale = Sale::query()->findOrFail($this->postSale($this->confirmed($input))['document_id']);
        $items = $sale->items()->orderBy('line_no')->get();
        $a = Reason::factory()->create(['type' => 'WASTE']);
        $b = Reason::factory()->create(['type' => 'WASTE']);
        $this->receive($sale, [['sale_item_id' => $items[0]->id, 'qty' => '2', 'disposition' => 'DESTROY', 'waste_reason_id' => $a->id],
            ['sale_item_id' => $items[1]->id, 'qty' => '2', 'disposition' => 'DESTROY', 'waste_reason_id' => $b->id]]);
        $waste = WasteDocumentLine::query()->orderBy('line_no')->get();
        $this->assertSame([$a->id, $b->id], $waste->pluck('reason_id')->all());
        $this->assertSame(['4.000', '2.000'], $waste->pluck('before_qty')->all());
        $this->assertSame(['2.000', '0.000'], $waste->pluck('after_qty')->all());
        $this->assertSame(2, $waste->pluck('sale_return_line_id')->unique()->count());
        $this->assertSame('0.000', StockBalance::query()->sum('qty'));
        $this->assertSame(1, StockEvent::query()->where('type', 'WASTE')->count());
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_ac53_two_rounded_lot_lines_return_in_parts_to_the_exact_original_group_amount(): void
    {
        $this->stock(['1.015', '2.015']);
        $sale = $this->sale('3.030', '12500');
        $items = $sale->items()->orderBy('line_no')->get();
        $this->assertSame(['12688', '25187'], $items->pluck('line_amount')->all());
        $this->receive($sale, [['sale_item_id' => $items[0]->id, 'qty' => '0.333', 'disposition' => 'SELLABLE'],
            ['sale_item_id' => $items[1]->id, 'qty' => '0.667', 'disposition' => 'SELLABLE']]);
        $this->receive($sale, [['sale_item_id' => $items[0]->id, 'qty' => '0.682', 'disposition' => 'SELLABLE'],
            ['sale_item_id' => $items[1]->id, 'qty' => '1.348', 'disposition' => 'HOLD']], 'return-final');
        $this->assertSame('37875', SaleReturn::query()->sum('total_original_amount'));
        $this->assertSame('37875', SaleReturn::query()->sum('total_effective_amount'));
        $this->assertSame('0', $this->revenue()['net_sales_amount']);
        $this->assertSame('3.030', StockBalance::query()->sum('qty'));
        $this->assertSame('0.000', app(SaleCorrectionState::class)->read($sale)['remaining_qty']);
    }

    public function test_multiple_price_bases_apply_only_to_remaining_quantity_and_each_return_is_nonnegative_with_final_net_zero(): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $item = $sale->items()->sole();
        $this->reprice($sale, '12');
        $r1 = $this->receive($sale);
        $this->assertSame(['20', '24', '-4'], [$r1['total_original_amount'], $r1['total_effective_amount'], $r1['price_reversal_delta']]);
        $p2 = $this->reprice($sale, '8', 'price-second');
        $this->assertSame('-32', $p2['total_revenue_delta']);
        $r2 = $this->receive($sale, [['sale_item_id' => $item->id, 'qty' => '3', 'disposition' => 'HOLD']], 'return-second');
        $r3 = $this->receive($sale, [['sale_item_id' => $item->id, 'qty' => '5', 'disposition' => 'SELLABLE']], 'return-final');
        $this->assertSame(['30', '24', '6'], [$r2['total_original_amount'], $r2['total_effective_amount'], $r2['price_reversal_delta']]);
        $this->assertSame(['50', '40', '10'], [$r3['total_original_amount'], $r3['total_effective_amount'], $r3['price_reversal_delta']]);
        $this->assertSame(['120', '64'], SaleCorrectionLine::query()->where('correction_type', 'PRICE')->orderBy('basis_version')->pluck('target_remaining_amount')->all());
        $this->assertSame('100', $sale->fresh()->total_amount);
        $this->assertSame('0', $this->revenue()['net_sales_amount']);
    }

    public function test_small_rounding_counterexample_does_not_create_a_negative_return(): void
    {
        $this->stock(['10']);
        $sale = $this->sale('10', '0.2');
        $item = $sale->items()->sole();
        $this->reprice($sale, '0.1');
        $amounts = [];
        foreach (['3', '2', '5'] as $index => $qty) {
            $amounts[] = $this->receive($sale, [['sale_item_id' => $item->id, 'qty' => $qty, 'disposition' => 'SELLABLE']], 'tiny-return-'.$index)['total_effective_amount'];
        }
        $this->assertSame(['0', '1', '0'], $amounts);
        $this->assertSame('2', SaleReturn::query()->sum('total_original_amount'));
        $this->assertSame('1', SaleReturn::query()->sum('total_effective_amount'));
        $this->assertSame('0', $this->revenue()['net_sales_amount']);
    }

    public function test_ac40_return_after_actual_close_uses_current_shift_and_freezes_negative_net_without_mutating_old_snapshot(): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $count = $this->approveCount($this->saveCount($this->beginCount()));
        $closed = $this->closeCount($count);
        $snapshot = ShiftCloseSnapshot::query()->findOrFail($closed['document_id']);
        $old = $snapshot->getAttributes();
        $this->nextShift();
        $result = $this->receive($sale);
        $this->assertSame($this->shift, $result['shift_id']);
        $this->assertNotSame($sale->shift_id, $result['shift_id']);
        $this->assertSame($old, $snapshot->fresh()->getAttributes());
        $newCount = $this->beginCount('return-count-begin');
        $totals = $newCount->cutoff_totals['revenue_totals'];
        $this->assertSame('0', $newCount->cutoff_sales_amount);
        $this->assertSame('-20', $totals['net_sales_amount']);
        $this->assertSame(['RETURN'], array_column($newCount->cutoff_totals['revenue_source_manifest'], 'type'));
        $this->assertSame('100', $snapshot->cutoff_totals['revenue_totals']['net_sales_amount']);
        $newCount = $this->approveCount($this->saveCount($newCount, key: 'return-count-save'));
        $newClose = $this->closeCount($newCount, 'return-count-close');
        $this->assertSame('-20', ShiftCloseSnapshot::query()->findOrFail($newClose['document_id'])->cutoff_totals['revenue_totals']['net_sales_amount']);
        $this->assertSame($old, $snapshot->fresh()->getAttributes());
    }

    public function test_price_source_is_in_frozen_revenue_manifest_even_without_stock_movement_and_counting_blocks_all_new_corrections(): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $price = $this->reprice($sale, '12');
        $events = StockEvent::query()->count();
        $count = $this->beginCount();
        $this->assertContains($price['document_id'], array_column($count->cutoff_totals['revenue_source_manifest'], 'id'));
        $this->assertSame('120', $count->cutoff_totals['revenue_totals']['net_sales_amount']);
        $this->assertSame($events, StockEvent::query()->count());
        $this->domain('SHIFT_COUNTING', fn () => app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $this->returnInput($sale)));
        $this->domain('SHIFT_COUNTING', fn () => app(PreviewSalePriceCorrection::class)->handle($this->actor, $sale->id, $this->priceInput($sale, '8')));
        $this->domain('SHIFT_COUNTING', fn () => $this->voidSale($sale));
        app(CancelStockCount::class)->handle($this->actor, $count->id, 'cancel-for-price', ['version' => $count->version]);
        $this->reprice($sale, '8', 'price-after-cancel');
        $this->assertSame('120', $count->fresh()->cutoff_totals['revenue_totals']['net_sales_amount']);
        $new = $this->beginCount('count-new-price');
        $this->assertSame('80', $new->cutoff_totals['revenue_totals']['net_sales_amount']);
    }

    public function test_stale_return_preview_after_reprice_never_silently_changes_money_and_leaves_no_claim(): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $input = $this->confirmedReturn($sale, $this->returnInput($sale));
        $this->reprice($sale, '12');
        $this->domain('SALE_CORRECTION_CHANGED', fn () => app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'stale-return', $input));
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertSame(0, RequestResult::query()->where('request_key', 'stale-return')->count());
        $this->assertSame('0.000', StockBalance::query()->sum('qty'));
    }

    public function test_return_replay_and_lookup_after_actual_close_expiry_and_revoked_write_permission_still_require_current_read(): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $input = $this->confirmedReturn($sale, $this->returnInput($sale));
        $result = app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'lost-return', $input);
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-04T00:00:00Z')));
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach(Permission::query()->where('code', 'sales.return')->sole());
        $this->assertResult($result, app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'lost-return', $input));
        $lookup = app(RequestResultLookup::class)->handle($this->actor, ['operation' => ReceiveSaleReturn::OPERATION, 'request_key' => 'lost-return', 'site_id' => $this->site->id]);
        $this->assertSame($result['document_id'], $lookup['document_id']);
        $this->assertSame('20', $lookup['total_effective_amount']);
        $this->assertDatabaseCount('sale_returns', 1);
        $role->permissions()->detach(Permission::query()->where('code', 'sales.view')->sole());
        $this->expectException(AuthorizationException::class);
        app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'lost-return', $input);
    }

    public function test_failure_after_linked_waste_rolls_back_receipt_waste_history_ledger_audit_and_claim_then_same_key_can_retry(): void
    {
        $this->stock(['2']);
        $sale = $this->sale('2');
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $input = $this->confirmedReturn($sale, $this->returnInput($sale, [['sale_item_id' => $sale->items()->sole()->id, 'qty' => '2', 'disposition' => 'DESTROY', 'waste_reason_id' => $reason->id]]));
        $beforeEvents = StockEvent::query()->count();
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $fail = true;
        Event::listen('eloquent.updated: '.SaleReturn::class, function (SaleReturn $return) use (&$fail): void {
            if ($fail && $return->status === 'POSTED') {
                throw new RuntimeException('Fail after linked receipt/waste before outer commit.');
            }
        });
        try {
            app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'failed-destroy', $input);
            $this->fail('Expected failure after both stock events.');
        } catch (RuntimeException $error) {
            $this->assertSame('Fail after linked receipt/waste before outer commit.', $error->getMessage());
        }
        $fail = false;
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertDatabaseCount('sale_return_lines', 0);
        $this->assertDatabaseCount('waste_documents', 0);
        $this->assertSame($beforeEvents, StockEvent::query()->count());
        $this->assertSame(0, RequestResult::query()->where('request_key', 'failed-destroy')->count());
        $this->assertSame(0, DB::table('audit_logs')->where('operation', ReceiveSaleReturn::OPERATION)->count());
        app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'failed-destroy', $input);
        $this->assertDatabaseCount('sale_returns', 1);
        $this->assertDatabaseCount('waste_documents', 1);
        $this->assertSame('0.000', StockBalance::query()->sum('qty'));
        foreach ($queries as $sql) {
            $this->assertDoesNotMatchRegularExpression('/\b(cash_sessions|cash_movements|payment_receipts|customer_accounts|debt_movements)\b/i', $sql);
        }
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_return_permission_does_not_grant_price_or_destroy_permission(): void
    {
        $this->stock(['2']);
        $sale = $this->sale('2');
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach(Permission::query()->whereIn('code', ['sales.prices.correct', 'wastage.create'])->pluck('id'));
        try {
            app(PreviewSalePriceCorrection::class)->handle($this->actor, $sale->id, $this->priceInput($sale, '8'));
            $this->fail('Return permission must not grant price correction.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('sale_corrections', 0);
        }
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $this->expectException(AuthorizationException::class);
        $this->receive($sale, [['sale_item_id' => $sale->items()->sole()->id, 'qty' => '2', 'disposition' => 'DESTROY', 'waste_reason_id' => $reason->id]]);
    }

    public function test_expired_preview_is_rejected_for_a_new_command_and_a_price_preview_cannot_be_used_for_a_return(): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $returnInput = $this->returnInput($sale);
        $price = app(PreviewSalePriceCorrection::class)->handle($this->actor, $sale->id, $this->priceInput($sale, '12'));
        $this->domain('SALE_CORRECTION_PREVIEW_INVALID', fn () => app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'wrong-preview-kind',
            [...$returnInput, 'preview_token' => $price['preview_token']]));
        $input = $this->confirmedReturn($sale, $returnInput);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:05:00.123456Z')));
        $this->domain('SALE_CORRECTION_PREVIEW_EXPIRED', fn () => app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'expired-return', $input));
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertSame(0, RequestResult::query()->whereIn('request_key', ['wrong-preview-kind', 'expired-return'])->count());
    }

    public function test_price_and_void_replays_keep_original_results_after_current_state_or_write_permission_has_changed(): void
    {
        $this->stock(['10']);
        $sale = $this->sale();
        $priceInput = $this->priceInput($sale, '12');
        $preview = app(PreviewSalePriceCorrection::class)->handle($this->actor, $sale->id, $priceInput);
        $priceInput += ['confirmed_price_change' => true, 'preview_token' => $preview['preview_token']];
        $price = app(AdjustSalePrice::class)->handle($this->actor, $sale->id, 'price-replay', $priceInput);
        $voidInput = $this->voidInput($sale);
        $void = app(VoidSale::class)->handle($this->actor, $sale->id, 'void-replay', $voidInput);
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach(Permission::query()->whereIn('code', ['sales.reverse', 'sales.prices.correct'])->pluck('id'));
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-04T00:00:00Z')));
        $this->assertResult($price, app(AdjustSalePrice::class)->handle($this->actor, $sale->id, 'price-replay', $priceInput));
        $this->assertResult($void, app(VoidSale::class)->handle($this->actor, $sale->id, 'void-replay', $voidInput));
        foreach ([['operation' => AdjustSalePrice::OPERATION, 'request_key' => 'price-replay', 'id' => $price['document_id']],
            ['operation' => VoidSale::OPERATION, 'request_key' => 'void-replay', 'id' => $void['document_id']]] as $expected) {
            $lookup = app(RequestResultLookup::class)->handle($this->actor, ['operation' => $expected['operation'], 'request_key' => $expected['request_key'], 'site_id' => $this->site->id]);
            $this->assertSame($expected['id'], $lookup['document_id']);
        }
        $this->assertDatabaseCount('sale_corrections', 2);
        $this->assertSame(1, StockEvent::query()->where('type', 'SALE_VOID')->count());
    }

    public function test_price_preview_becomes_stale_when_the_last_remaining_quantity_is_returned(): void
    {
        $this->stock(['2']);
        $sale = $this->sale('2');
        $input = $this->priceInput($sale, '12');
        $preview = app(PreviewSalePriceCorrection::class)->handle($this->actor, $sale->id, $input);
        $this->receive($sale, $this->allReturnLines($sale));
        $this->domain('SALE_CORRECTION_CHANGED', fn () => app(AdjustSalePrice::class)->handle($this->actor, $sale->id, 'price-after-full-return',
            [...$input, 'confirmed_price_change' => true, 'preview_token' => $preview['preview_token']]));
        $this->assertDatabaseCount('sale_corrections', 0);
        $this->assertSame(0, RequestResult::query()->where('request_key', 'price-after-full-return')->count());
    }

    public function test_individually_valid_fragments_cannot_overflow_the_quantity_sum_before_the_remaining_cap_is_checked(): void
    {
        $this->stock(['2']);
        $sale = $this->sale('2');
        $item = $sale->items()->sole();
        $input = $this->returnInput($sale, [['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'SELLABLE'],
            ['sale_item_id' => $item->id, 'qty' => '999999999999999.999', 'disposition' => 'HOLD']]);
        $this->domain('RETURN_QTY_EXCEEDED', fn () => app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $input));
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertSame('0.000', StockBalance::query()->sum('qty'));
    }

    public function test_separate_price_changes_cannot_overflow_the_effective_amount_of_the_whole_sale(): void
    {
        $this->stock(['2000000']);
        $input = $this->input('1000000', '0');
        $input['groups'][] = $input['groups'][0];
        $sale = Sale::query()->findOrFail($this->postSale($this->confirmed($input))['document_id']);
        $groups = $sale->groups()->orderBy('group_no')->get();
        $price = $this->priceInput($sale, '90000000000000');
        $price['groups'] = [['sale_group_id' => $groups[0]->id, 'new_unit_price' => '90000000000000']];
        $preview = app(PreviewSalePriceCorrection::class)->handle($this->actor, $sale->id, $price);
        app(AdjustSalePrice::class)->handle($this->actor, $sale->id, 'large-first-group', [...$price, 'confirmed_price_change' => true, 'preview_token' => $preview['preview_token']]);
        $price['groups'] = [['sale_group_id' => $groups[1]->id, 'new_unit_price' => '90000000000000']];
        try {
            app(PreviewSalePriceCorrection::class)->handle($this->actor, $sale->id, $price);
            $this->fail('Whole-sale amount must stay representable after separate group changes.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('groups', $error->errors());
        }
        $this->assertDatabaseCount('sale_corrections', 1);
        $this->assertSame('90000000000000000000', app(SaleCorrectionState::class)->read($sale)['remaining_amount']);
        $this->assertSame('0', $sale->fresh()->total_amount);
    }

    public function test_net_revenue_checks_its_final_amount_after_exact_signed_cancellation_instead_of_overflowing_an_intermediate_sum(): void
    {
        $this->stock(['2000000']);
        $first = $this->sale('1000000', '90000000000000');
        $second = Sale::query()->findOrFail($this->postSale($this->confirmed($this->input('1000000', '0')), 'sale-second')['document_id']);
        $this->reprice($second, '90000000000000');
        $this->voidSale($first);
        $this->receive($second, $this->allReturnLines($second));
        $count = $this->beginCount();
        $totals = $count->cutoff_totals['revenue_totals'];
        $this->assertSame('90000000000000000000', $totals['raw_sales_amount']);
        $this->assertSame('90000000000000000000', $totals['price_correction_delta']);
        $this->assertSame('90000000000000000000', $totals['void_base_amount']);
        $this->assertSame('-90000000000000000000', $totals['linked_return_delta']);
        $this->assertSame('0', $totals['net_sales_amount']);
        $this->assertSame('2000000.000', $count->cutoff_total_qty);
    }

    public function test_strict_return_and_price_payloads_reject_frozen_money_float_unknown_keys_and_missing_explicit_confirmation(): void
    {
        $this->stock(['2']);
        $sale = $this->sale('2');
        foreach ([['total_effective_amount' => '1'], ['lines' => [['sale_item_id' => $sale->items()->sole()->id, 'qty' => 1.0, 'disposition' => 'SELLABLE']]],
            ['lines' => [['sale_item_id' => $sale->items()->sole()->id, 'qty' => '1', 'disposition' => 'SELLABLE', 'price_basis_id' => null]]]] as $changes) {
            try {
                app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, [...$this->returnInput($sale), ...$changes]);
                $this->fail('Untrusted source/money/decimal must be rejected.');
            } catch (ValidationException) {
                $this->assertDatabaseCount('sale_returns', 0);
            }
        }
        $price = $this->priceInput($sale, '8');
        $preview = app(PreviewSalePriceCorrection::class)->handle($this->actor, $sale->id, $price);
        $this->expectException(ValidationException::class);
        app(AdjustSalePrice::class)->handle($this->actor, $sale->id, 'missing-confirm', [...$price, 'preview_token' => $preview['preview_token']]);
    }

    /** @param array<string, mixed> $expected
     * @param  array<string, mixed>  $actual
     */
    private function assertResult(array $expected, array $actual): void
    {
        $canonical = app(CanonicalPayload::class);
        $this->assertSame($canonical->normalize($expected), $canonical->normalize($actual));
    }

    /** @return array<string, int|string> */
    private function revenue(): array
    {
        return app(SaleRevenueSnapshot::class)->capture(Shift::query()->findOrFail($this->shift))['revenue_totals'];
    }
}
