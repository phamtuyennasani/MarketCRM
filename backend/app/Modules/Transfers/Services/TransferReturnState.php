<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\Transfer;
use App\Models\TransferResolution;
use App\Models\TransferReturnClosure;
use App\Models\TransferReturnReceipt;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;

/** Persisted reservation sources; confirmation attestations do not change stock. */
final class TransferReturnState
{
    /** @return array<string, mixed> */
    public function read(Transfer $transfer, bool $lock = false): array
    {
        $connection = $transfer->getConnectionName() ?? 'mysql';
        $resolutions = TransferResolution::on($connection)->where('transfer_id', $transfer->id)->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $receipts = TransferReturnReceipt::on($connection)->whereIn('resolution_id', $resolutions->modelKeys())->where('status', 'POSTED')->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $closures = TransferReturnClosure::on($connection)->whereIn('resolution_id', $resolutions->modelKeys())->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $byLine = [];
        $byDiscrepancy = [];
        foreach ($resolutions as $resolution) {
            if ($resolution->type !== 'RETURN_TO_SOURCE' || $resolution->source_site_id !== $transfer->source_site_id
                || $resolution->destination_site_id !== $transfer->destination_site_id || $resolution->site_id !== $transfer->destination_site_id) {
                throw $this->invalid();
            }
            $received = Quantity::of('0');
            foreach ($receipts->where('resolution_id', $resolution->id) as $receipt) {
                if ($receipt->transfer_id !== $transfer->id || $receipt->site_id !== $transfer->source_site_id || $receipt->version !== 1) {
                    throw $this->invalid();
                }
                $received = $received->plus(Quantity::of($receipt->qty));
            }
            $children = $closures->where('resolution_id', $resolution->id);
            if ($children->count() > 1) {
                throw $this->invalid();
            }
            $released = Quantity::of($children->first()->qty ?? '0');
            $qty = Quantity::of($resolution->qty);
            $reserved = $qty->minus($received)->minus($released);
            if ($reserved->isNegative() || $received->toString() !== $resolution->received_qty
                || $released->toString() !== $resolution->released_qty || $reserved->toString() !== $resolution->reserved_qty) {
                throw $this->invalid();
            }
            $status = match (true) {
                $released->isPositive() => $received->isPositive() ? 'CLOSED_WITH_REMAINDER' : 'CANCELLED',
                ! $reserved->isPositive() => 'RECEIVED',
                $received->isPositive() => 'PARTIALLY_RECEIVED',
                default => 'PENDING_RECEIPT',
            };
            if ($resolution->status !== $status) {
                throw $this->invalid();
            }
            $row = $byLine[$resolution->transfer_line_id] ?? ['returned_qty' => '0.000', 'reserved_qty' => '0.000', 'return_released_qty' => '0.000'];
            foreach (['returned_qty' => $received, 'reserved_qty' => $reserved, 'return_released_qty' => $released] as $key => $value) {
                $row[$key] = Quantity::of($row[$key])->plus($value)->toString();
            }
            $byLine[$resolution->transfer_line_id] = $row;
            $byDiscrepancy[$resolution->discrepancy_id] = Quantity::of($byDiscrepancy[$resolution->discrepancy_id] ?? '0')->plus($reserved)->toString();
        }

        return ['lines' => $byLine, 'reserved_by_discrepancy' => $byDiscrepancy, 'receipts' => $receipts,
            'manifest' => ['resolutions' => $resolutions->map->getAttributes()->all(), 'return_receipts' => $receipts->map->getAttributes()->all(),
                'return_closures' => $closures->map->getAttributes()->all()]];
    }

    private function invalid(): DomainError
    {
        return new DomainError('TRANSFER_RETURN_HISTORY_INVALID', 'Lịch sử nhận trả hoặc phần dành không khớp chứng từ nguồn.');
    }
}
