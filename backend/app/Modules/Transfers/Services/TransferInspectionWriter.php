<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\Shift;
use App\Models\Transfer;
use App\Models\TransferCompensationPosting;
use App\Models\TransferDiscrepancy;
use App\Models\TransferDiscrepancyLink;
use App\Models\TransferInspection;
use App\Models\TransferInspectionLine;
use App\Models\TransferReceiptLine;
use App\Models\TransferReturnReceipt;
use App\Models\TransferTransitWaste;
use App\Models\User;
use App\Support\Clock\Clock;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Support\Str;

final class TransferInspectionWriter
{
    public function __construct(private TransferLineState $state, private TransferReturnState $returnState, private Clock $clock) {}

    /** Called in the command transaction under both Site/Transfer locks.
     * @return array{inspection: TransferInspection, discrepancies: list<TransferDiscrepancy>}
     */
    public function record(User $actor, Transfer $transfer, Shift $shift, string $reason): array
    {
        $state = $this->state->read($transfer, lock: true);
        $inspection = TransferInspection::query()->create(['code' => $this->code('KC'), 'transfer_id' => $transfer->id,
            'site_id' => $shift->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'status' => 'POSTED', 'version' => 1, 'created_by' => $actor->id, 'posted_by' => $actor->id,
            'posted_at' => $this->clock->now(), 'source_fingerprint' => $state['source_fingerprint'],
            'source_manifest' => $state['lines'], 'notes' => $reason]);
        $discrepancies = [];
        foreach ($state['lines'] as $index => $line) {
            $short = Quantity::of($line['transit_qty'])->minus(Quantity::of($line['short_qty']));
            if ($short->isNegative()) {
                throw new DomainError('TRANSFER_HISTORY_INVALID', 'Chênh thiếu đã vượt phần đang chuyển.');
            }
            $source = TransferInspectionLine::query()->create(['transfer_inspection_id' => $inspection->id,
                'transfer_id' => $transfer->id, 'transfer_line_id' => $line['transfer_line_id'], 'lot_id' => $line['lot_id'],
                'product_id' => $line['product_id'], 'line_no' => $index + 1, 'transit_qty' => $line['transit_qty'],
                'free_qty' => $line['free_qty'], 'accepted_qty' => $line['accepted_qty'], 'represented_short_qty' => $line['short_qty'],
                'short_qty' => $short->toString(), 'source_manifest' => $line]);
            if ($short->isPositive()) {
                $discrepancies[] = TransferDiscrepancy::query()->create(['transfer_id' => $transfer->id,
                    'transfer_line_id' => $line['transfer_line_id'], 'lot_id' => $line['lot_id'], 'product_id' => $line['product_id'],
                    'line_no' => $index + 1, 'destination_site_id' => $shift->site_id, 'type' => 'SHORT',
                    'transfer_receipt_line_id' => null, 'transfer_inspection_line_id' => $source->id,
                    'declared_qty' => $short->toString(), 'unresolved_qty' => $short->toString(), 'status' => 'OPEN',
                    'observed_location' => null, 'reason' => $reason, 'created_by' => $actor->id,
                    'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'version' => 1]);
            }
        }

        return ['inspection' => $inspection, 'discrepancies' => $discrepancies];
    }

    public function receivedAdditional(TransferReceiptLine $source): void
    {
        $remaining = Quantity::of($source->accepted_qty);
        $state = $this->returnState->read($source->transfer, lock: true);
        $shorts = TransferDiscrepancy::query()->where('transfer_id', $source->transfer_id)->where('transfer_line_id', $source->transfer_line_id)
            ->where('type', 'SHORT')->where('status', 'OPEN')->orderBy('created_at')->orderBy('id')->lockForUpdate()->get();
        foreach ($shorts as $short) {
            if (! $remaining->isPositive()) {
                break;
            }
            $unresolved = Quantity::of($short->unresolved_qty)->minus(Quantity::of($state['reserved_by_discrepancy'][$short->id] ?? '0'));
            if (! $unresolved->isPositive()) {
                continue;
            }
            $qty = $remaining->compareTo($unresolved) > 0 ? $unresolved : $remaining;
            $this->resolve($short, $qty, 'RECEIVE_ADDITIONAL', $source->transfer_receipt_id, $source->id);
            $remaining = $remaining->minus($qty);
        }
    }

    public function wasted(TransferTransitWaste $source): void
    {
        $short = TransferDiscrepancy::query()->whereKey($source->discrepancy_id)->where('type', 'SHORT')->lockForUpdate()->firstOrFail();
        $this->resolve($short, Quantity::of($source->qty), 'TRANSIT_WASTE', $source->id, $source->id);
    }

    public function returned(TransferReturnReceipt $source): void
    {
        $short = TransferDiscrepancy::query()->whereKey($source->resolution->discrepancy_id)->where('type', 'SHORT')->lockForUpdate()->firstOrFail();
        $this->resolve($short, Quantity::of($source->qty), 'RETURN_TO_SOURCE', $source->id, $source->id);
    }

    public function compensated(TransferCompensationPosting $source): void
    {
        if ($source->stage !== 'SUPPLEMENT_RECEIPT' || $source->status !== 'POSTED' || $source->compensation->status !== 'POSTED') {
            throw new DomainError('TRANSFER_COMPENSATION_STATE_INVALID', 'Chỉ giải quyết chênh thừa bằng chuỗi bù đã ghi đủ.');
        }
        $excess = TransferDiscrepancy::query()->whereKey($source->compensation->discrepancy_id)->where('type', 'EXCESS')->lockForUpdate()->firstOrFail();
        $this->resolve($excess, Quantity::of($source->qty), 'COMPENSATION_RECEIPT', $source->id, $source->id);
    }

    private function resolve(TransferDiscrepancy $short, Quantity $qty, string $type, string $documentId, string $lineId): void
    {
        $after = Quantity::of($short->unresolved_qty)->minus($qty);
        if ($after->isNegative() || ! $qty->isPositive() || $short->version >= 4294967295) {
            throw new DomainError('TRANSFER_DISCREPANCY_CHANGED', 'Chênh lệch không còn đủ lượng hoặc phiên bản để ghi xử lý.');
        }
        TransferDiscrepancyLink::query()->create(['transfer_discrepancy_id' => $short->id, 'type' => $type,
            'source_document_id' => $documentId, 'source_line_id' => $lineId, 'qty' => $qty->toString()]);
        $short->fill(['unresolved_qty' => $after->toString(), 'status' => $after->isPositive() ? 'OPEN' : 'RESOLVED', 'version' => $short->version + 1])->save();
    }

    private function code(string $prefix): string
    {
        return $prefix.'-'.$this->clock->now()->setTimezone(new \DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12));
    }
}
