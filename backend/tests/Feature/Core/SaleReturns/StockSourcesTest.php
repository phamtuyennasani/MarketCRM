<?php

namespace Tests\Feature\Core\SaleReturns;

use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\WasteDocument;
use App\Models\WasteDocumentLine;
use App\Modules\Inventory\Actions\ChangeStockCondition;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Inventory\Sources\SaleReturnStockSourceResolver;
use App\Modules\Inventory\Sources\SaleReturnWasteStockSourceResolver;
use App\Modules\Inventory\Sources\SaleVoidStockSourceResolver;
use App\Modules\Inventory\Sources\WasteDocumentStockSourceResolver;
use App\Modules\Sales\Actions\AdjustSalePrice;
use App\Modules\Sales\Actions\PreviewSalePriceCorrection;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Sales\Actions\VoidSale;
use App\Modules\Sales\Services\SaleCorrectionState;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Feature\Core\Sales\SalesTestCase;

class StockSourcesTest extends SalesTestCase
{
    public function test_mixed_return_uses_exact_original_lot_and_receives_destroy_into_hold_before_linked_waste(): void
    {
        $sale = $this->sold();
        $original = $sale->getAttributes();
        $fifo = $this->lots[0]->fifo_at;
        $item = $sale->items()->sole();
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $return = $this->receive($sale, [
            ['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'SELLABLE'],
            ['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'HOLD'],
            ['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'DESTROY', 'waste_reason_id' => $reason->id],
        ]);
        $receipt = $this->event('SALE_RETURN', $return->id);
        $this->assertSame(['HOLD' => '2.000', 'SELLABLE' => '1.000'], $receipt->movements()->orderBy('condition')->pluck('qty_delta', 'condition')->all());
        $waste = WasteDocument::query()->where('sale_return_id', $return->id)->sole();
        $this->assertSame('1.000', $waste->total_qty);
        $this->assertSame($return->lines()->where('disposition', 'DESTROY')->sole()->id, $waste->lines()->sole()->sale_return_line_id);
        $this->assertSame('6.000', StockBalance::query()->where('condition', 'SELLABLE')->sole()->qty);
        $this->assertSame('1.000', StockBalance::query()->where('condition', 'HOLD')->sole()->qty);
        $this->assertSame($original, $sale->fresh()->getAttributes());
        $this->assertTrue($fifo->equalTo($this->lots[0]->fresh()->fifo_at));
        $this->assertDatabaseCount('lots', 1);
        $this->reject('STOCK_SOURCE_NOT_POSTED', fn () => app(WasteDocumentStockSourceResolver::class)->authorize($this->actor, 'WASTE', $waste->id,
            $this->movements($this->event('SALE_RETURN_WASTE', $waste->id))));
        $movements = $this->movements($this->event('SALE_RETURN_WASTE', $waste->id));
        $this->reject('STOCK_SOURCE_LINES_MISMATCH', function () use ($waste, $movements): void {
            // A forged ordinary header must not launder a derived Return line.
            // Match the current balance so the old normal proof would accept
            // every quantity/reason/aggregate without the source-line guard.
            $waste->update(['sale_return_id' => null, 'sale_return_version' => null]);
            $waste->lines()->sole()->update(['before_qty' => '1', 'after_qty' => '0']);
            app(WasteDocumentStockSourceResolver::class)->authorize($this->actor, 'WASTE', $waste->id, $movements);
        });
        $this->assertSame($return->id, $waste->fresh()->sale_return_id);
        $this->assertSame('2.000', $waste->lines()->sole()->before_qty);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_same_lot_destroy_fragments_keep_separate_reasons_and_balance_chain_but_one_aggregated_movement(): void
    {
        $this->stock(['10']);
        $input = $this->input('2', '10');
        $input['groups'][] = ['product_id' => $this->product->id, 'total_qty' => '2', 'unit_price' => '20'];
        $sale = Sale::query()->findOrFail($this->postSale($this->confirmed($input))['document_id']);
        $items = $sale->items()->orderBy('line_no')->get();
        $reasons = [Reason::factory()->create(['type' => 'WASTE']), Reason::factory()->create(['type' => 'WASTE'])];
        $return = $this->receive($sale, [
            ['sale_item_id' => $items[0]->id, 'qty' => '1', 'disposition' => 'DESTROY', 'waste_reason_id' => $reasons[0]->id],
            ['sale_item_id' => $items[1]->id, 'qty' => '1', 'disposition' => 'DESTROY', 'waste_reason_id' => $reasons[1]->id],
        ]);
        $waste = WasteDocument::query()->where('sale_return_id', $return->id)->sole();
        $rows = $waste->lines()->orderBy('line_no')->get();
        $this->assertCount(2, $rows);
        $this->assertSame([$reasons[0]->id, $reasons[1]->id], $rows->pluck('reason_id')->all());
        $this->assertSame(['2.000', '1.000'], $rows->pluck('before_qty')->all());
        $this->assertSame(['1.000', '0.000'], $rows->pluck('after_qty')->all());
        $this->assertSame(2, $rows->pluck('sale_return_line_id')->unique()->count());
        $this->assertSame('-2.000', $this->event('SALE_RETURN_WASTE', $waste->id)->movements()->sole()->qty_delta);
        $this->assertSame('6.000', StockBalance::query()->where('condition', 'SELLABLE')->sole()->qty);
        $this->assertSame('0.000', StockBalance::query()->where('condition', 'HOLD')->sole()->qty);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_receipt_resolver_rejects_missing_extra_duplicate_wrong_quantity_condition_and_scope_movements(): void
    {
        $sale = $this->sold();
        $return = $this->receive($sale, [['sale_item_id' => $sale->items()->sole()->id, 'qty' => '1', 'disposition' => 'SELLABLE']]);
        $return->update(['status' => 'POSTING']);
        $lines = $this->movements($this->event('SALE_RETURN', $return->id));
        DB::transaction(fn () => app(SaleReturnStockSourceResolver::class)->authorize($this->actor, 'SALE_RETURN', $return->id, $lines));
        $this->addToAssertionCount(1);
        $wrongQty = $lines;
        $wrongQty[0]['qty_delta'] = '2.000';
        $wrongCondition = $lines;
        $wrongCondition[0]['condition'] = 'HOLD';
        $wrongSite = $lines;
        $wrongSite[0]['site_id'] = (string) Str::uuid();
        $wrongShift = $lines;
        $wrongShift[0]['shift_id'] = (string) Str::uuid();
        foreach ([[], [...$lines, ...$lines], $wrongQty, $wrongCondition, $wrongSite, $wrongShift] as $candidate) {
            $this->reject('STOCK_SOURCE_LINES_MISMATCH', fn () => app(SaleReturnStockSourceResolver::class)->authorize($this->actor, 'SALE_RETURN', $return->id, $candidate));
        }
        $this->reject('STOCK_SOURCE_LINES_MISMATCH', fn () => app(SaleReturnStockSourceResolver::class)->authorize($this->actor, 'WASTE', $return->id, $lines));
    }

    public function test_receipt_proof_rebuilds_money_and_cumulative_projection_instead_of_trusting_matching_forged_totals(): void
    {
        $sale = $this->sold();
        $return = $this->receive($sale, [['sale_item_id' => $sale->items()->sole()->id, 'qty' => '1', 'disposition' => 'SELLABLE']]);
        $return->update(['status' => 'POSTING', 'total_original_amount' => '9', 'total_effective_amount' => '9']);
        $line = $return->lines()->sole();
        $line->update(['allocated_return_amount' => '9', 'effective_return_amount' => '9']);
        $movements = $this->movements($this->event('SALE_RETURN', $return->id));
        $this->reject('STOCK_SOURCE_LINES_MISMATCH', fn () => app(SaleReturnStockSourceResolver::class)->authorize($this->actor, 'SALE_RETURN', $return->id, $movements));
        $return->update(['total_original_amount' => '10', 'total_effective_amount' => '10']);
        $line->update(['allocated_return_amount' => '10', 'effective_return_amount' => '10', 'original_returned_qty_before' => '1', 'original_returned_qty_after' => '2']);
        $this->reject('STOCK_SOURCE_LINES_MISMATCH', fn () => app(SaleReturnStockSourceResolver::class)->authorize($this->actor, 'SALE_RETURN', $return->id, $movements));
        $line->update(['original_returned_qty_before' => '0', 'original_returned_qty_after' => '1']);
        $return->update(['source_fingerprint' => hash('sha256', 'forged source')]);
        $this->reject('STOCK_SOURCE_LINES_MISMATCH', fn () => app(SaleReturnStockSourceResolver::class)->authorize($this->actor, 'SALE_RETURN', $return->id, $movements));
    }

    public function test_void_source_rejects_price_correction_and_checks_original_quantities_and_effective_basis(): void
    {
        $sale = $this->sold();
        $priceInput = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Đổi giá phần chưa trả',
            'groups' => [['sale_group_id' => $sale->groups()->sole()->id, 'new_unit_price' => '8']]];
        $preview = app(PreviewSalePriceCorrection::class)->handle($this->actor, $sale->id, $priceInput);
        $price = app(AdjustSalePrice::class)->handle($this->actor, $sale->id, 'source-price', [...$priceInput,
            'preview_token' => $preview['preview_token'], 'confirmed_price_change' => true]);
        $this->reject('SALE_VOID_SOURCE_NOT_POSTED', fn () => app(SaleVoidStockSourceResolver::class)->authorize($this->actor, 'SALE_VOID', $price['document_id'], []));
        $state = app(SaleCorrectionState::class)->read($sale);
        $result = app(VoidSale::class)->handle($this->actor, $sale->id, 'source-void', ['site_id' => $this->site->id,
            'expected_shift_id' => $this->shift, 'source_fingerprint' => $state['source_fingerprint'],
            'reason' => 'Khách chưa nhận toàn bộ hàng', 'confirmed_not_delivered' => true]);
        $void = SaleCorrection::query()->findOrFail($result['document_id']);
        $movements = $this->movements($this->event('SALE_CORRECTION', $void->id));
        DB::transaction(fn () => app(SaleVoidStockSourceResolver::class)->authorize($this->actor, 'SALE_VOID', $void->id, $movements));
        $this->assertSame('40', $void->effective_void_amount);
        $this->assertSame('10.000', StockBalance::query()->where('condition', 'SELLABLE')->sole()->qty);
        $line = $void->lines()->sole();
        $line->update(['qty' => '4']);
        $this->reject('STOCK_SOURCE_LINES_MISMATCH', fn () => app(SaleVoidStockSourceResolver::class)->authorize($this->actor, 'SALE_VOID', $void->id, $movements));
    }

    public function test_destroy_cannot_spend_an_existing_hold_balance_without_the_actual_receipt_event_and_rolls_back_everything(): void
    {
        $this->stock(['10']);
        app(ChangeStockCondition::class)->handle($this->actor, 'existing-hold', ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'from_condition' => 'SELLABLE', 'to_condition' => 'HOLD', 'reason' => 'Hàng tạm giữ từ trước',
            'lines' => [['lot_id' => $this->lots[0]->id, 'qty' => '2']]]);
        $sale = Sale::query()->findOrFail($this->postSale($this->confirmed($this->input('5', '10')))['document_id']);
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $events = StockEvent::count();
        $hook = 'eloquent.created: '.SaleReturnLine::class;
        Event::listen($hook, function (SaleReturnLine $line): void {
            $return = SaleReturn::query()->findOrFail($line->sale_return_id);
            $waste = WasteDocument::query()->create(['code' => 'FORGED-EARLY-WASTE', 'site_id' => $this->site->id,
                'shift_id' => $this->shift, 'business_period_id' => $return->business_period_id, 'status' => 'POSTED', 'version' => 1,
                'created_by' => $this->actor->id, 'posted_by' => $this->actor->id, 'posted_at' => app(Clock::class)->now(),
                'total_qty' => '1', 'sale_return_id' => $return->id, 'sale_return_version' => 1, 'attachment_ids' => []]);
            WasteDocumentLine::query()->create(['waste_document_id' => $waste->id, 'sale_return_line_id' => $line->id,
                'site_id' => $this->site->id, 'location_id' => $line->location_id, 'lot_id' => $line->lot_id, 'product_id' => $line->product_id,
                'line_no' => 1, 'condition' => 'HOLD', 'qty' => '1', 'before_qty' => '2', 'after_qty' => '1', 'reason_id' => $line->waste_reason_id]);
            app(PostStockEvent::class)->post($this->actor, 'WASTE', 'SALE_RETURN_WASTE', $waste->id, 'early-waste', [[
                'site_id' => $this->site->id, 'location_id' => $line->location_id, 'lot_id' => $line->lot_id, 'condition' => 'HOLD', 'qty_delta' => '-1.000',
                'shift_id' => $this->shift, 'business_period_id' => $return->business_period_id,
            ]]);
        });
        try {
            $this->receive($sale, [['sale_item_id' => $sale->items()->sole()->id, 'qty' => '1', 'disposition' => 'DESTROY', 'waste_reason_id' => $reason->id]]);
            $this->fail('Existing HOLD stock cannot replace the return receipt proof.');
        } catch (DomainError $error) {
            $this->assertSame('STOCK_SOURCE_LINES_MISMATCH', $error->errorCode);
        } finally {
            Event::forget($hook);
        }
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('2.000', StockBalance::query()->where('condition', 'HOLD')->sole()->qty);
        $this->assertSame('3.000', StockBalance::query()->where('condition', 'SELLABLE')->sole()->qty);
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertDatabaseCount('waste_documents', 0);
        $this->assertSame(0, RequestResult::query()->where('operation', ReceiveSaleReturn::OPERATION)->count());
    }

    public function test_destroy_proof_rejects_a_different_reason_and_a_broken_current_balance_chain(): void
    {
        $sale = $this->sold();
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $return = $this->receive($sale, [['sale_item_id' => $sale->items()->sole()->id, 'qty' => '1', 'disposition' => 'DESTROY', 'waste_reason_id' => $reason->id]]);
        $return->update(['status' => 'POSTING']);
        $waste = WasteDocument::query()->where('sale_return_id', $return->id)->sole();
        $line = $waste->lines()->sole();
        StockBalance::query()->where('lot_id', $line->lot_id)->where('condition', 'HOLD')->update(['qty' => '1.000']);
        $movements = $this->movements($this->event('SALE_RETURN_WASTE', $waste->id));
        DB::transaction(fn () => app(SaleReturnWasteStockSourceResolver::class)->authorize($this->actor, 'WASTE', $waste->id, $movements));
        $this->addToAssertionCount(1);
        $line->update(['reason_id' => Reason::factory()->create(['type' => 'WASTE'])->id]);
        $this->reject('STOCK_SOURCE_LINES_MISMATCH', fn () => app(SaleReturnWasteStockSourceResolver::class)->authorize($this->actor, 'WASTE', $waste->id, $movements));
        $line->update(['reason_id' => $reason->id, 'before_qty' => '2', 'after_qty' => '1']);
        $this->reject('STOCK_SOURCE_LINES_MISMATCH', fn () => app(SaleReturnWasteStockSourceResolver::class)->authorize($this->actor, 'WASTE', $waste->id, $movements));
    }

    private function sold(): Sale
    {
        $this->stock(['10']);

        return Sale::query()->findOrFail($this->postSale($this->confirmed($this->input('5', '10')))['document_id']);
    }

    private function receive(Sale $sale, array $lines): SaleReturn
    {
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Nhận trả có nguồn gốc', 'lines' => $lines];
        $preview = app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $input);
        $result = app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'source-return', [...$input, 'preview_token' => $preview['preview_token']]);

        return SaleReturn::query()->findOrFail($result['document_id']);
    }

    private function event(string $source, string $id): StockEvent
    {
        return StockEvent::query()->where('source_document_type', $source)->where('source_document_id', $id)->sole();
    }

    private function movements(StockEvent $event): array
    {
        return $event->movements()->orderBy('line_no')->get()->map(fn ($line): array => $line->only([
            'site_id', 'location_id', 'lot_id', 'condition', 'qty_delta', 'shift_id', 'business_period_id',
        ]))->all();
    }

    private function reject(string $code, Closure $action): void
    {
        try {
            DB::transaction($action);
            $this->fail('Expected '.$code);
        } catch (DomainError $error) {
            $this->assertSame($code, $error->errorCode);
        }
    }
}
