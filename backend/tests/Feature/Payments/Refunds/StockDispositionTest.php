<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\CashSession;
use App\Models\Lot;
use App\Models\Reason;
use App\Models\ReceivableEntry;
use App\Models\RefundObligation;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockMovement;
use App\Models\WasteDocument;
use App\Models\WasteDocumentLine;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Reporting\Queries\ReportQuery;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Sales\Services\SaleRevenueSnapshot;
use Illuminate\Support\Facades\DB;

/** Manual-approval cases import historical LEGACY_MANUAL_SPLIT checkpoints; new returns use DEBT_FIRST. */
class StockDispositionTest extends RefundsCommandTestCase
{
    public function test_cn42_cash_return_restocks_good_goods_destroys_damaged_goods_and_approves_sale_value_without_inventing_unknown_cost(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $item = $sale->items()->orderBy('line_no')->firstOrFail();
        $lot = Lot::query()->findOrFail($item->lot_id);
        $this->assertSame('8.000', $item->qty);
        $this->assertSame('PENDING', $lot->cost_status);
        $this->assertNull($lot->current_cost_version_id);
        $this->assertSame(0, $lot->costVersions()->count());
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'reason' => 'Nhận ba kg hàng tốt và hai kg hàng hỏng của đúng lô đã bán.',
            'lines' => [
                ['sale_item_id' => $item->id, 'qty' => '3', 'disposition' => 'SELLABLE'],
                ['sale_item_id' => $item->id, 'qty' => '2', 'disposition' => 'DESTROY', 'waste_reason_id' => $reason->id],
            ]];
        $preview = app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $input);
        $input['preview_token'] = $preview['preview_token'];
        $moneyBefore = $this->rowDigests(['cash_events', 'cash_sessions', 'receivable_entries', 'customer_site_accounts']);
        $result = $this->withHistoricalManualSplitReturnFixture(
            fn (): array => app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'cn42-mixed-return', $input),
        );
        $return = SaleReturn::query()->whereKey($result['document_id'])->firstOrFail();
        $resolution = ReturnFinancialResolution::query()->whereKey($result['financial_resolution_id'])->firstOrFail();
        $this->assertSame(['5.000', '200000', '200000', '0', 'PENDING_REVIEW'], [$return->total_qty,
            $return->total_original_amount, $return->total_effective_amount, $return->price_reversal_delta, $return->financial_status]);
        $this->assertSame(['RETURN', $return->id, $sale->id, '200000', 'PENDING_REVIEW'], [$resolution->source_kind,
            $resolution->source_id, $resolution->sale_id, $resolution->return_value, $resolution->status]);
        $this->assertSame($moneyBefore, $this->rowDigests(array_keys($moneyBefore)));

        $lines = $return->lines()->orderBy('line_no')->get();
        $this->assertSame(['SELLABLE', 'DESTROY'], $lines->pluck('disposition')->all());
        $this->assertSame([$item->id, $item->id], $lines->pluck('sale_item_id')->all());
        $this->assertSame([$lot->id, $lot->id], $lines->pluck('lot_id')->all());
        $this->assertSame(['120000', '80000'], $lines->pluck('effective_return_amount')->all());
        $this->assertSame(['SELLABLE', 'HOLD'], $lines->pluck('condition')->all());
        $event = StockEvent::query()->whereKey($result['stock_event_id'])->firstOrFail();
        $this->assertSame(['SALE_RETURN', 'SALE_RETURN', $return->id], [$event->type, $event->source_document_type, $event->source_document_id]);
        $this->assertSame(['HOLD' => '2.000', 'SELLABLE' => '3.000'], StockMovement::query()->where('event_id', $event->id)
            ->where('lot_id', $lot->id)->orderBy('condition')->pluck('qty_delta', 'condition')->all());
        $waste = WasteDocument::query()->whereKey($result['waste_document_id'])->firstOrFail();
        $wasteLine = WasteDocumentLine::query()->where('waste_document_id', $waste->id)->sole();
        $this->assertSame([$return->id, 'POSTED', '2.000'], [$waste->sale_return_id, $waste->status, $waste->total_qty]);
        $this->assertSame([$lines[1]->id, $lot->id, 'HOLD', '2.000', '2.000', '0.000', $reason->id], [$wasteLine->sale_return_line_id,
            $wasteLine->lot_id, $wasteLine->condition, $wasteLine->qty, $wasteLine->before_qty, $wasteLine->after_qty, $wasteLine->reason_id]);
        $wasteEvent = StockEvent::query()->whereKey($result['waste_event_id'])->firstOrFail();
        $this->assertSame(['WASTE', 'SALE_RETURN_WASTE', $waste->id], [$wasteEvent->type, $wasteEvent->source_document_type, $wasteEvent->source_document_id]);
        $wasteMovement = StockMovement::query()->where('event_id', $wasteEvent->id)->sole();
        $this->assertSame([$lot->id, 'HOLD', '-2.000'], [$wasteMovement->lot_id, $wasteMovement->condition, $wasteMovement->qty_delta]);
        $this->assertSame(['HOLD' => '0.000', 'SELLABLE' => '3.000'], StockBalance::query()->where('lot_id', $lot->id)
            ->where('location_id', $lines[0]->location_id)->orderBy('condition')->pluck('qty', 'condition')->all());
        $this->assertSame('31.000', StockBalance::query()->where('location_id', $lines[0]->location_id)->sum('qty'));

        $shift = Shift::query()->findOrFail($this->shift);
        $revenue = app(SaleRevenueSnapshot::class)->capture($shift);
        $this->assertSame(['400000', '200000', '200000', '3.000', '2.000'], [
            $revenue['revenue_totals']['raw_sales_amount'], $revenue['revenue_totals']['return_effective_amount'],
            $revenue['revenue_totals']['net_sales_amount'], $revenue['revenue_totals']['return_sellable_qty'],
            $revenue['revenue_totals']['return_destroy_qty']]);
        $stockAfter = $this->rowDigests(['sales', 'sale_items', 'sale_returns', 'sale_return_lines', 'stock_events',
            'stock_movements', 'stock_balances', 'waste_documents', 'waste_document_lines', 'lots', 'lot_cost_versions']);
        $approval = $this->returnApprovalInput($resolution);
        $approvalPreview = app(PreviewReturnResolution::class)->handle($this->actor, $approval);
        $approval['preview_token'] = $approvalPreview['preview_token'];
        $approved = app(ApproveReturnResolution::class)->handle($this->actor, 'cn42-mixed-approval', $approval);
        $this->assertSame(['125000', '75000'], [$approved['refund_amount'], $approved['debt_cancel_amount']]);
        $this->assertSame('1075000', $this->account()->balance);
        $this->assertSame('-75000', ReceivableEntry::query()->where('entry_type', 'RETURN_DEBT_CANCEL')->sole()->signed_amount);
        $obligation = RefundObligation::query()->whereKey($approved['refund_obligation_id'])->firstOrFail();
        $this->assertSame(['RETURN', '125000', '0', '125000', '0', 1, 'APPROVED_PENDING_PAYOUT'], [$obligation->source_type,
            $obligation->approved_amount, $obligation->paid_amount, $obligation->remaining_amount, $obligation->reserved_amount,
            $obligation->version, $obligation->status]);
        $this->assertSame('250000', CashSession::query()->findOrFail($this->checkoutSession->id)->posted_balance);
        $this->assertSame(0, DB::table('refund_payouts')->count());
        $this->assertSame($stockAfter, $this->rowDigests(array_keys($stockAfter)));
        $this->assertSame($revenue, app(SaleRevenueSnapshot::class)->capture($shift));

        $costs = app(ReportQuery::class)->read($this->actor, 'costs', ['site_ids' => [$this->site->id], 'include_costs' => true]);
        $this->assertTrue($costs['cost_scope']['included']);
        $this->assertSame(['PENDING_COST', '2.000', false, null, null], [$costs['summary']['costs']['valuation_status'],
            $costs['summary']['costs']['missing_waste_qty'], $costs['summary']['costs']['waste_complete'],
            $costs['summary']['costs']['waste_cost_amount'], $costs['summary']['costs']['net_cogs_amount']]);
        $this->assertSame('PENDING', $lot->fresh()->cost_status);
        $this->assertNull($lot->fresh()->current_cost_version_id);
        $this->assertSame(0, $lot->costVersions()->count());

        $after = $this->rowDigests();
        $replayed = app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'cn42-mixed-return', $input);
        $this->assertSame('PENDING_REVIEW', $result['effective_financial_status']);
        $this->assertSame('APPROVED_PENDING_PAYOUT', $replayed['effective_financial_status']);
        // Current read status may advance; every immutable command fact must still match.
        unset($result['effective_financial_status'], $replayed['effective_financial_status']);
        $this->assertRefundResult($result, $replayed);
        $this->assertRefundResult($approved, app(ApproveReturnResolution::class)->handle($this->actor, 'cn42-mixed-approval', $approval));
        $this->assertSame($after, $this->rowDigests());
        $this->assertLedgersReconcile();
    }
}
