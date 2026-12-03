<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\InventoryAdjustmentLine;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationPosting;
use App\Modules\Inventory\Services\StockCountBook;
use App\Support\Decimal\Quantity;

/** Historical proof is independent of the shifts used for the new postings. */
final class TransferCompensationOrigin
{
    public function __construct(private StockCountBook $book) {}

    /** @return array<string, mixed>|null */
    public function read(Transfer $transfer, TransferCompensation $case, bool $lock = false, string $connection = 'mysql'): ?array
    {
        if ($case->correction_of_line_id === null) {
            return null;
        }
        $origin = InventoryAdjustmentLine::on($connection)->whereKey($case->correction_of_line_id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if ($origin === null) {
            return null;
        }
        $document = $origin->document;
        $count = $document->count;
        $countLine = $origin->countLine;
        $shift = $document->shift;
        $snapshot = ShiftCloseSnapshot::on($connection)->where('shift_id', $shift->id)->first();
        $event = StockEvent::on($connection)->where('type', 'COUNT_ADJUSTMENT')->where('source_document_type', 'STOCK_COUNT_ADJUSTMENT')
            ->where('source_document_id', $document->id)->first();
        $movements = $event?->movements()->where('site_id', $case->source_site_id)->where('location_id', $origin->location_id)
            ->where('lot_id', $case->lot_id)->where('condition', 'SELLABLE')->get();
        $movement = $movements?->first();
        $restored = TransferCompensationPosting::on($connection)->where('stage', 'COUNT_CORRECTION')->where('status', 'POSTED')
            ->whereHas('compensation', fn ($query) => $query->where('status', 'POSTED')->where('correction_of_line_id', $origin->id))->sum('qty');
        $restoredQty = Quantity::of((string) $restored)->toString();
        $remaining = Quantity::of($origin->qty_delta)->isNegative()
            ? Quantity::of($origin->qty_delta)->negated()->minus(Quantity::of($restoredQty))->toString() : '0.000';
        $valid = $origin->site_id === $case->source_site_id && $origin->lot_id === $case->lot_id && $origin->product_id === $case->product_id
            && $origin->condition === 'SELLABLE' && Quantity::of($origin->qty_delta)->isNegative()
            && $document->status === 'POSTED' && $document->site_id === $case->source_site_id && $document->stock_count_version === $count->approved_version
            && $count->status === 'POSTED' && $count->site_id === $document->site_id && $count->shift_id === $document->shift_id
            && $count->business_period_id === $document->business_period_id && $count->version === $count->approved_version + 1
            && hash_equals($count->approved_fingerprint ?? '', $this->book->fingerprint($count, $count->lines()->orderBy('line_no')->get()))
            && $shift->status === 'CLOSED' && $shift->site_id === $document->site_id && $shift->business_period_id === $document->business_period_id
            && $countLine->stock_count_id === $count->id && $countLine->site_id === $origin->site_id
            && $countLine->location_id === $origin->location_id && $countLine->lot_id === $origin->lot_id && $countLine->product_id === $origin->product_id
            && $countLine->condition === $origin->condition && $countLine->expected_qty === $origin->before_qty
            && $countLine->actual_qty === $origin->after_qty && $countLine->adjustment_qty === $origin->qty_delta
            && $countLine->adjustment_reason_id === $origin->reason_id && $countLine->verification_note === $origin->verification_note
            && $snapshot !== null && $snapshot->stock_count_id === $count->id && $snapshot->stock_count_version === $count->approved_version
            && $snapshot->closed_by === $document->posted_by && in_array($event?->id, $snapshot->close_event_ids, true)
            && $event->actor_id === $document->posted_by
            && $movements !== null && $movements->count() === 1 && $movement !== null && $movement->qty_delta === $origin->qty_delta
            && $movement->shift_id === $document->shift_id && $movement->business_period_id === $document->business_period_id
            && $document->posted_at >= $transfer->dispatched_at;

        return ['line' => $origin->getAttributes(), 'document_id' => $document->id, 'document_status' => $document->status,
            'document_version' => $document->version, 'stock_count_version' => $document->stock_count_version,
            'document_shift_id' => $document->shift_id, 'document_business_period_id' => $document->business_period_id,
            'document_posted_by' => $document->posted_by, 'count_id' => $count->id, 'count_status' => $count->status,
            'count_version' => $count->version, 'approved_version' => $count->approved_version, 'approved_fingerprint' => $count->approved_fingerprint,
            'count_line' => $countLine->getAttributes(), 'shift_status' => $shift->status,
            'closed_snapshot' => $snapshot?->only(['id', 'version', 'stock_count_id', 'stock_count_version', 'snapshot_fingerprint', 'closed_by', 'close_event_ids']),
            'event_id' => $event?->id, 'event_actor_id' => $event?->actor_id, 'movement' => $movement?->getAttributes(),
            'restored_qty' => $restoredQty, 'remaining_qty' => $remaining, 'valid' => $valid];
    }
}
