<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Sources;

use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\User;
use App\Models\WasteDocument;
use App\Support\Decimal\Quantity;

final class SaleReturnWasteStockSourceResolver implements StockSourceResolver
{
    public function __construct(private SaleReturnSourceProof $proof) {}

    public function siteIds(string $documentId): array
    {
        return [WasteDocument::query()->findOrFail($documentId)->site_id];
    }

    public function authorize(User $actor, string $type, string $documentId, array $lines): void
    {
        $scope = WasteDocument::query()->findOrFail($documentId);
        if ($scope->sale_return_id === null) {
            throw $this->proof->mismatch();
        }
        [$return, $returnLines] = $this->proof->lock($actor, $scope->sale_return_id);
        $document = WasteDocument::query()->whereKey($documentId)->lockForUpdate()->firstOrFail();
        if ($type !== 'WASTE' || $document->status !== 'POSTED' || $document->posted_by !== $actor->id
            || $document->stock_count_id !== null || $document->sale_return_id !== $return->id
            || $document->sale_return_version !== $return->version || $document->site_id !== $return->site_id
            || $document->shift_id !== $return->shift_id || $document->business_period_id !== $return->business_period_id) {
            throw $this->proof->mismatch();
        }
        // The actual receipt event must already exist in this transaction. A
        // pre-existing HOLD balance alone cannot authorize destroying a return.
        $receipt = StockEvent::query()->where('type', 'SALE_RETURN')->where('source_document_type', 'SALE_RETURN')
            ->where('source_document_id', $return->id)->lockForUpdate()->first();
        if (! $receipt || $receipt->actor_id !== $actor->id) {
            throw $this->proof->mismatch();
        }
        $receiptRows = $receipt->movements()->orderBy('line_no')->lockForUpdate()->get();
        if ($receiptRows->contains(fn ($movement): bool => $movement->event_type !== 'SALE_RETURN')) {
            throw $this->proof->mismatch();
        }
        $this->proof->assertMovements($return, $this->proof->expected($return, $returnLines), array_values($receiptRows->map(fn ($movement): array => $movement->only([
            'site_id', 'location_id', 'lot_id', 'condition', 'qty_delta', 'shift_id', 'business_period_id',
        ]))->all()));
        $destroy = $returnLines->where('disposition', 'DESTROY')->keyBy('id');
        $wasteLines = $document->lines()->orderBy('line_no')->lockForUpdate()->get();
        if ($destroy->isEmpty() || $wasteLines->count() !== $destroy->count()) {
            throw $this->proof->mismatch();
        }
        $seen = [];
        $running = [];
        $expected = [];
        $total = Quantity::of('0');
        foreach ($wasteLines as $line) {
            $original = $destroy->get($line->sale_return_line_id);
            $key = $this->proof->key($document->site_id, $line->location_id, $line->lot_id, 'HOLD');
            if (! $original || isset($seen[$original->id]) || $line->site_id !== $return->site_id || $line->condition !== 'HOLD'
                || $line->stock_count_line_id !== null || $line->location_id !== $original->location_id || $line->lot_id !== $original->lot_id
                || $line->product_id !== $original->product_id || $line->qty !== $original->qty || $line->reason_id !== $original->waste_reason_id) {
                throw $this->proof->mismatch();
            }
            if (! isset($running[$key])) {
                $running[$key] = Quantity::of(StockBalance::query()->where('location_id', $line->location_id)
                    ->where('lot_id', $line->lot_id)->where('condition', 'HOLD')->value('qty') ?? '0');
            }
            $qty = Quantity::of($line->qty);
            $before = $running[$key];
            $after = $before->minus($qty);
            if ($before->toString() !== $line->before_qty || $after->isNegative() || $after->toString() !== $line->after_qty) {
                throw $this->proof->mismatch();
            }
            $seen[$original->id] = true;
            $running[$key] = $after;
            $expected[$key] = Quantity::of($expected[$key] ?? '0')->minus($qty)->toString();
            $total = $total->plus($qty);
        }
        if ($total->toString() !== $document->total_qty) {
            throw $this->proof->mismatch();
        }
        $this->proof->assertMovements($return, $expected, $lines);
    }
}
