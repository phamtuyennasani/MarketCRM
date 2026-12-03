<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferDiscrepancyLink;
use App\Models\TransferInspection;
use App\Models\TransferInspectionLine;
use App\Models\TransferLine;
use App\Models\TransferReceipt;
use App\Models\TransferReceiptAllocation;
use App\Models\TransferReceiptLine;
use App\Models\TransferTransitWaste;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;

final class TransferLineState
{
    private const QUANTITIES = ['planned_qty', 'dispatched_qty', 'accepted_qty', 'sellable_qty', 'hold_qty',
        'transit_waste_qty', 'transit_qty', 'reserved_qty', 'free_qty', 'excess_qty', 'short_qty', 'returned_qty', 'return_released_qty',
        'additional_dispatched_qty', 'additional_received_qty'];

    public function __construct(private CanonicalPayload $payloads, private TransferReturnState $returnState, private TransferCompensationState $compensationState) {}

    /** Caller owns a consistent report snapshot or the two Site locks. POSTING
     * children are deliberately excluded while their ledger source is proved.
     *
     * @return array<string, mixed>
     */
    public function read(Transfer $transfer, bool $lock = false): array
    {
        $connection = $transfer->getConnectionName() ?? 'mysql';
        $lines = TransferLine::on($connection)->where('transfer_id', $transfer->id)->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $receipts = TransferReceipt::on($connection)->where('transfer_id', $transfer->id)->where('status', 'POSTED')->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $receiptLines = TransferReceiptLine::on($connection)->whereIn('transfer_receipt_id', $receipts->modelKeys())->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $allocations = TransferReceiptAllocation::on($connection)->whereIn('transfer_receipt_line_id', $receiptLines->modelKeys())->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $wastes = TransferTransitWaste::on($connection)->where('transfer_id', $transfer->id)->where('status', 'POSTED')->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $inspections = TransferInspection::on($connection)->where('transfer_id', $transfer->id)->where('status', 'POSTED')->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $inspectionLines = TransferInspectionLine::on($connection)->whereIn('transfer_inspection_id', $inspections->modelKeys())->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $discrepancies = TransferDiscrepancy::on($connection)->where('transfer_id', $transfer->id)->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $links = TransferDiscrepancyLink::on($connection)->whereIn('transfer_discrepancy_id', $discrepancies->modelKeys())->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $returns = $this->returnState->read($transfer, $lock);
        $compensations = $this->compensationState->read($transfer, $lock);
        $rows = [];
        foreach ($lines as $line) {
            $rows[$line->id] = ['transfer_line_id' => $line->id, 'line_no' => $line->line_no, 'lot_id' => $line->lot_id,
                'product_id' => $line->product_id, ...array_fill_keys(self::QUANTITIES, '0.000'),
                'planned_qty' => $line->planned_qty, 'dispatched_qty' => $line->dispatched_qty ?? '0.000'];
        }
        $receiptLineById = $receiptLines->keyBy('id');
        $byReceiptLine = [];
        foreach ($allocations as $allocation) {
            $parent = $receiptLineById->get($allocation->transfer_receipt_line_id);
            if (! $parent || ! isset($rows[$parent->transfer_line_id])) {
                throw $this->invalid();
            }
            $key = match ($allocation->condition) {
                'SELLABLE' => 'sellable_qty', 'HOLD' => 'hold_qty', default => throw $this->invalid(),
            };
            $this->add($rows[$parent->transfer_line_id], $key, $allocation->qty);
            $byReceiptLine[$parent->id] = Quantity::of($byReceiptLine[$parent->id] ?? '0')->plus(Quantity::of($allocation->qty))->toString();
        }
        foreach ($receiptLines as $line) {
            if (! isset($rows[$line->transfer_line_id]) || $line->accepted_qty !== ($byReceiptLine[$line->id] ?? '0.000')
                || Quantity::of($line->accepted_qty)->plus(Quantity::of($line->excess_qty))->toString() !== $line->declared_qty) {
                throw $this->invalid();
            }
            $this->add($rows[$line->transfer_line_id], 'accepted_qty', $line->accepted_qty);
        }
        foreach ($compensations['lines'] as $lineId => $additional) {
            if (! isset($rows[$lineId])) {
                throw $this->invalid();
            }
            $this->add($rows[$lineId], 'dispatched_qty', $additional['additional_dispatched_qty']);
            $this->add($rows[$lineId], 'additional_dispatched_qty', $additional['additional_dispatched_qty']);
            $this->add($rows[$lineId], 'additional_received_qty', $additional['additional_received_qty']);
        }
        foreach ($compensations['receipts'] as $receipt) {
            $lineId = $receipt->compensation->transfer_line_id;
            $this->add($rows[$lineId], 'accepted_qty', $receipt->qty);
            $this->add($rows[$lineId], $receipt->condition === 'SELLABLE' ? 'sellable_qty' : 'hold_qty', $receipt->qty);
        }
        foreach ($wastes as $waste) {
            if (! isset($rows[$waste->transfer_line_id])) {
                throw $this->invalid();
            }
            $this->add($rows[$waste->transfer_line_id], 'transit_waste_qty', $waste->qty);
        }
        $resolved = [];
        $resolvedByReceipt = [];
        $resolvedByWaste = [];
        $resolvedByReturn = [];
        $resolvedByCompensation = [];
        $discrepancyById = $discrepancies->keyBy('id');
        $wasteById = $wastes->keyBy('id');
        foreach ($links as $link) {
            $discrepancy = $discrepancyById->get($link->transfer_discrepancy_id);
            if (! $discrepancy || $discrepancy->type !== ($link->type === 'COMPENSATION_RECEIPT' ? 'EXCESS' : 'SHORT')) {
                throw $this->invalid();
            }
            if ($link->type === 'RECEIVE_ADDITIONAL') {
                $source = $receiptLineById->get($link->source_line_id);
                if (! $source || $source->transfer_receipt_id !== $link->source_document_id || $source->transfer_line_id !== $discrepancy->transfer_line_id) {
                    throw $this->invalid();
                }
                $resolvedByReceipt[$source->id] = Quantity::of($resolvedByReceipt[$source->id] ?? '0')->plus(Quantity::of($link->qty))->toString();
                if (Quantity::of($resolvedByReceipt[$source->id])->compareTo(Quantity::of($source->accepted_qty)) > 0) {
                    throw $this->invalid();
                }
            } elseif ($link->type === 'TRANSIT_WASTE') {
                $source = $wasteById->get($link->source_document_id);
                if (! $source || $link->source_line_id !== $source->id || $source->discrepancy_id !== $discrepancy->id
                    || $source->transfer_line_id !== $discrepancy->transfer_line_id) {
                    throw $this->invalid();
                }
                $resolvedByWaste[$source->id] = Quantity::of($resolvedByWaste[$source->id] ?? '0')->plus(Quantity::of($link->qty))->toString();
            } elseif ($link->type === 'RETURN_TO_SOURCE') {
                $source = $returns['receipts']->firstWhere('id', $link->source_document_id);
                if (! $source || $link->source_line_id !== $source->id || $source->resolution->discrepancy_id !== $discrepancy->id
                    || $source->resolution->transfer_line_id !== $discrepancy->transfer_line_id || $source->qty !== $link->qty) {
                    throw $this->invalid();
                }
                $resolvedByReturn[$source->id] = Quantity::of($resolvedByReturn[$source->id] ?? '0')->plus(Quantity::of($link->qty))->toString();
            } elseif ($link->type === 'COMPENSATION_RECEIPT') {
                $source = $compensations['receipts']->firstWhere('id', $link->source_document_id);
                if (! $source || $link->source_line_id !== $source->id || $source->compensation->discrepancy_id !== $discrepancy->id
                    || $source->compensation->transfer_line_id !== $discrepancy->transfer_line_id || $source->qty !== $link->qty) {
                    throw $this->invalid();
                }
                $resolvedByCompensation[$source->id] = Quantity::of($resolvedByCompensation[$source->id] ?? '0')->plus(Quantity::of($link->qty))->toString();
            } else {
                throw $this->invalid();
            }
            $resolved[$link->transfer_discrepancy_id] = Quantity::of($resolved[$link->transfer_discrepancy_id] ?? '0')
                ->plus(Quantity::of($link->qty))->toString();
        }
        foreach ($wastes as $waste) {
            if (($resolvedByWaste[$waste->id] ?? '0.000') !== $waste->qty) {
                throw $this->invalid();
            }
        }
        foreach ($returns['receipts'] as $receipt) {
            if (($resolvedByReturn[$receipt->id] ?? '0.000') !== $receipt->qty) {
                throw $this->invalid();
            }
        }
        foreach ($compensations['receipts'] as $receipt) {
            if (($resolvedByCompensation[$receipt->id] ?? '0.000') !== $receipt->qty) {
                throw $this->invalid();
            }
        }
        $inspectionLineById = $inspectionLines->keyBy('id');
        foreach ($discrepancies as $discrepancy) {
            $source = $discrepancy->type === 'SHORT' ? $inspectionLineById->get($discrepancy->transfer_inspection_line_id)
                : $receiptLineById->get($discrepancy->transfer_receipt_line_id);
            $declared = $discrepancy->type === 'SHORT' ? $source?->getAttribute('short_qty') : $source?->getAttribute('excess_qty');
            if (! $source || $source->transfer_line_id !== $discrepancy->transfer_line_id || $declared !== $discrepancy->declared_qty) {
                throw $this->invalid();
            }
            $remaining = Quantity::of($discrepancy->declared_qty)->minus(Quantity::of($resolved[$discrepancy->id] ?? '0'));
            if (! isset($rows[$discrepancy->transfer_line_id]) || $remaining->isNegative() || $remaining->toString() !== $discrepancy->unresolved_qty
                || ($remaining->isPositive() ? 'OPEN' : 'RESOLVED') !== $discrepancy->status
                || Quantity::of($returns['reserved_by_discrepancy'][$discrepancy->id] ?? '0')->compareTo($remaining) > 0) {
                throw $this->invalid();
            }
            $key = match ($discrepancy->type) {
                'SHORT' => 'short_qty', 'EXCESS' => 'excess_qty', default => throw $this->invalid(),
            };
            $this->add($rows[$discrepancy->transfer_line_id], $key, $discrepancy->unresolved_qty);
        }
        foreach ($returns['reserved_by_discrepancy'] as $discrepancyId => $reservedQty) {
            $short = $discrepancyById->get($discrepancyId);
            if (! $short || $short->type !== 'SHORT' || Quantity::of($reservedQty)->compareTo(Quantity::of($short->unresolved_qty)) > 0) {
                throw $this->invalid();
            }
        }
        $totals = array_fill_keys(self::QUANTITIES, '0.000');
        foreach ($rows as &$row) {
            $returned = $returns['lines'][$row['transfer_line_id']] ?? ['returned_qty' => '0.000', 'reserved_qty' => '0.000', 'return_released_qty' => '0.000'];
            $row['returned_qty'] = $returned['returned_qty'];
            $row['return_released_qty'] = $returned['return_released_qty'];
            $transit = Quantity::of($row['dispatched_qty'])->minus(Quantity::of($row['accepted_qty']))->minus(Quantity::of($row['transit_waste_qty']))
                ->minus(Quantity::of($row['returned_qty']));
            $reserved = Quantity::of($returned['reserved_qty']);
            if ($transit->isNegative() || $reserved->compareTo($transit) > 0 || Quantity::of($row['short_qty'])->compareTo($transit) > 0) {
                throw $this->invalid();
            }
            $row['transit_qty'] = $transit->toString();
            $row['reserved_qty'] = $reserved->toString();
            $row['free_qty'] = $transit->minus($reserved)->toString();
            foreach (self::QUANTITIES as $key) {
                $this->add($totals, $key, $row[$key]);
            }
        }
        unset($row);
        $inspectionCompleted = $inspections->isNotEmpty();
        $status = match (true) {
            $transfer->status === 'DRAFT' => 'DRAFT',
            $transfer->status === 'CANCELLED' => 'CANCELLED',
            $totals['short_qty'] !== '0.000' || $totals['excess_qty'] !== '0.000' => 'DISCREPANCY',
            $totals['transit_qty'] === '0.000' => 'COMPLETED',
            $receipts->isNotEmpty() || $wastes->isNotEmpty() => 'PARTIALLY_RECEIVED',
            default => 'IN_TRANSIT',
        };
        $header = array_intersect_key($transfer->getAttributes(), array_flip(['id', 'code', 'source_site_id', 'destination_site_id',
            'status', 'version', 'created_by', 'notes', 'dispatch_shift_id', 'dispatch_business_period_id', 'dispatched_by', 'dispatched_at',
            'dispatched_version', 'cancelled_by', 'cancelled_at', 'cancellation_reason', 'created_at', 'updated_at']));
        $fingerprint = ['transfer' => $header, 'lines' => $lines->map->getAttributes()->all(),
            'receipts' => $receipts->map->getAttributes()->all(), 'receipt_lines' => $receiptLines->map->getAttributes()->all(),
            'allocations' => $allocations->map->getAttributes()->all(), 'wastes' => $wastes->map->getAttributes()->all(),
            'inspections' => $inspections->map->getAttributes()->all(), 'inspection_lines' => $inspectionLines->map->getAttributes()->all(),
            'discrepancies' => $discrepancies->map->getAttributes()->all(), 'links' => $links->map->getAttributes()->all(),
            'returns' => $returns['manifest'], 'compensations' => $compensations['manifest']];
        $ordered = array_values($rows);
        usort($ordered, fn (array $a, array $b): int => $a['line_no'] <=> $b['line_no']);

        return ['source_fingerprint' => $this->payloads->hash($fingerprint), 'lines' => $ordered, 'totals' => $totals,
            'derived_status' => $status, 'inspection_completed' => $inspectionCompleted,
            'receipts' => $receipts->modelKeys(), 'inspections' => $inspections->modelKeys(),
            'discrepancies' => $discrepancies->modelKeys(), 'wastes' => $wastes->modelKeys(),
            'reserved_by_discrepancy' => $returns['reserved_by_discrepancy']];
    }

    /** @param array<string, mixed> $row */
    private function add(array &$row, string $key, string $quantity): void
    {
        $row[$key] = Quantity::of($row[$key])->plus(Quantity::of($quantity))->toString();
    }

    private function invalid(): DomainError
    {
        return new DomainError('TRANSFER_HISTORY_INVALID', 'Nguồn điều chuyển không khớp lịch sử đã ghi. Cần đối chiếu chứng từ trước khi tiếp tục.');
    }
}
