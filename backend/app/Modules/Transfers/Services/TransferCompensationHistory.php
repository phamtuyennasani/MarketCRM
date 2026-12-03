<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Support\Decimal\Quantity;

/** Curated immutable sources; operational shift state and later cost are absent. */
final class TransferCompensationHistory
{
    /** @return array<string, mixed> */
    public function dispatch(Transfer $transfer, TransferCompensation $case, string $connection = 'mysql'): array
    {
        $line = $transfer->lines()->whereKey($case->transfer_line_id)->firstOrFail();
        $event = StockEvent::on($connection)->where('type', 'TRANSFER_DISPATCH')->where('source_document_type', 'TRANSFER')
            ->where('source_document_id', $transfer->id)->first();
        $movements = $event?->movements()->where('lot_id', $case->lot_id)->orderBy('line_no')->get();
        $source = StockLocation::on($connection)->where('type', 'SITE')->where('site_id', $case->source_site_id)->firstOrFail();
        $transit = StockLocation::on($connection)->where('type', 'TRANSIT')->where('transfer_id', $transfer->id)->firstOrFail();
        $valid = $event !== null && $event->actor_id === $transfer->dispatched_by && $transfer->dispatched_at !== null
            && $transfer->dispatched_version !== null && $line->dispatched_qty !== null && $line->dispatched_qty === $line->planned_qty
            && $movements !== null && $movements->count() === 2;
        if ($valid) {
            $expected = [$source->id => Quantity::of($line->dispatched_qty)->negated()->toString(), $transit->id => $line->dispatched_qty];
            foreach ($movements as $movement) {
                if (! array_key_exists($movement->location_id, $expected) || $movement->qty_delta !== $expected[$movement->location_id]
                    || $movement->site_id !== $case->source_site_id || $movement->shift_id !== $transfer->dispatch_shift_id
                    || $movement->business_period_id !== $transfer->dispatch_business_period_id || $movement->condition !== 'SELLABLE') {
                    $valid = false;
                    break;
                }
                unset($expected[$movement->location_id]);
            }
        }

        return ['header' => ['id' => $transfer->id, 'source_site_id' => $transfer->source_site_id, 'destination_site_id' => $transfer->destination_site_id,
            'dispatch_shift_id' => $transfer->dispatch_shift_id, 'dispatch_business_period_id' => $transfer->dispatch_business_period_id,
            'dispatched_version' => $transfer->dispatched_version, 'dispatched_by' => $transfer->dispatched_by,
            'dispatched_at' => $transfer->dispatched_at?->utc()->format('Y-m-d\TH:i:s.u\Z')],
            'event' => $event?->only(['id', 'type', 'source_document_type', 'source_document_id', 'actor_id']),
            'movements' => $movements?->map->getAttributes()->all() ?? [], 'valid' => $valid];
    }

    /** @return array<string, mixed> */
    public function receipt(TransferCompensation $case): array
    {
        $excess = $case->discrepancy;
        $line = $excess->receiptLine;
        $receipt = $line?->receipt;

        return ['header' => $receipt?->only(['id', 'transfer_id', 'site_id', 'shift_id', 'business_period_id', 'status', 'version',
            'created_by', 'posted_by', 'source_fingerprint']),
            'valid' => $receipt !== null && $receipt->status === 'POSTED' && $receipt->transfer_id === $case->transfer_id
                && $receipt->site_id === $case->destination_site_id && $line->transfer_line_id === $case->transfer_line_id];
    }
}
