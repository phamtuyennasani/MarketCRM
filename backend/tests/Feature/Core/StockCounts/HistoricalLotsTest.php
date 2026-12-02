<?php

namespace Tests\Feature\Core\StockCounts;

use App\Models\Lot;
use App\Models\PurchasePlan;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;

class HistoricalLotsTest extends StockCountTestCase
{
    public function test_exhausted_previous_shift_lot_is_excluded_from_the_next_count_and_cost_snapshot_but_unexpected_positive_stock_is_rejected(): void
    {
        $this->stock(['10']);
        $oldLot = $this->lots[0];
        $this->postSale($this->confirmed($this->input('10')));
        $first = $this->approveCount($this->saveCount($this->beginCount()));
        $firstResult = $this->closeCount($first);
        $oldSnapshot = ShiftCloseSnapshot::query()->findOrFail($firstResult['document_id']);
        $oldFingerprint = $oldSnapshot->snapshot_fingerprint;
        // A sold out in this shift, so its original closing cost history remains.
        $this->assertSame([$oldLot->id], $oldSnapshot->costLots()->pluck('lot_id')->all());
        $oldBalance = StockBalance::query()->where('lot_id', $oldLot->id)->where('condition', 'SELLABLE')->sole();
        $this->assertSame('0.000', $oldBalance->qty);

        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'history-period-next', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'history-period-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->shift = app(OpenShift::class)->handle($this->actor, 'history-shift-open', ['site_id' => $this->site->id, 'business_period_id' => $period['document_id']])['document_id'];
        $plans = app(PurchasePlanCommands::class);
        $planResult = $plans->save($this->actor, 'history-plan-save', ['site_id' => $this->site->id, 'code' => 'HISTORY-PLAN-B',
            'supplier_id' => Supplier::factory()->create()->id, 'expected_date' => '2026-12-03',
            'lines' => [['product_id' => $this->product->id, 'planned_qty' => '7']]]);
        $plans->send($this->actor, $planResult['document_id'], 'history-plan-send', ['site_id' => $this->site->id, 'version' => 1]);
        $plan = PurchasePlan::query()->findOrFail($planResult['document_id']);
        $receipt = app(ReceiveGoods::class)->handle($this->actor, $plan->id, 'history-receive-b', ['site_id' => $this->site->id,
            'expected_shift_id' => $this->shift, 'version' => $plan->version,
            'lines' => [['purchase_plan_line_id' => $plan->lines()->sole()->id, 'accepted_qty' => '7']]]);
        $newLot = Lot::query()->whereHas('originReceiptLine', fn ($query) => $query->where('goods_receipt_id', $receipt['document_id']))->sole();
        $count = $this->saveCount($this->beginCount('history-count-next'), [], 'history-save-next');
        $this->assertSame([$newLot->id], $count->lines()->distinct()->pluck('lot_id')->all());
        $this->assertSame('7.000', $count->cutoff_total_qty);
        $this->assertSame('0.000', $count->cutoff_sales_qty);
        $this->assertSame('0.000', $oldBalance->fresh()->qty);
        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'history-submit-next', ['version' => $count->version]);
        $count->refresh();
        app(ApproveStockCount::class)->handle($this->actor, $count->id, 'history-approve-next', ['version' => $count->version]);
        $count->refresh();

        // An ignored historical zero row must not hide unexpected positive stock.
        $oldBalance->update(['qty' => '1.000']);
        $this->domain('STOCK_COUNT_BOOK_CHANGED', fn () => $this->closeCount($count, 'history-close-next'));
        $this->assertDatabaseCount('shift_close_snapshots', 1);
        $oldBalance->update(['qty' => '0.000']);
        $closed = $this->closeCount($count, 'history-close-next');
        $snapshot = ShiftCloseSnapshot::query()->findOrFail($closed['document_id']);
        $this->assertSame([$newLot->id], $snapshot->costLots()->pluck('lot_id')->all());
        $this->assertSame('PENDING', $snapshot->costLots()->sole()->cost_status);
        $this->assertSame('7.000', $snapshot->actual_total_qty);
        $this->assertSame([$newLot->id], array_values(array_unique(array_column($snapshot->book_rows, 'lot_id'))));
        $this->assertSame($oldFingerprint, $oldSnapshot->fresh()->snapshot_fingerprint);
        $this->assertSame([$oldLot->id], $oldSnapshot->costLots()->pluck('lot_id')->all());
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }
}
