<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleCorrectionLine;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;

final class SaleCorrectionState
{
    public function __construct(private CanonicalPayload $payloads, private AllocateReturnAmount $amounts) {}

    /** Caller owns a report snapshot, or has already locked Site/Shift/Sale.
     * @return array{source_fingerprint: string, is_voided: bool, items: list<array<string, mixed>>, returned_qty: string, remaining_qty: string, remaining_amount: string, corrections: list<array<string, mixed>>, returns: list<array<string, mixed>>}
     */
    public function read(Sale $sale, bool $lock = false, ?string $excludeCorrectionId = null): array
    {
        $connection = $sale->getConnectionName();
        $sourceItems = $sale->items()->with(['lot', 'product'])->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $corrections = SaleCorrection::on($connection)->where('sale_id', $sale->id)->where('status', 'POSTED')
            ->when($excludeCorrectionId !== null, fn ($query) => $query->where('id', '<>', $excludeCorrectionId))
            ->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $correctionLines = SaleCorrectionLine::on($connection)->whereIn('sale_correction_id', $corrections->modelKeys())->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $returns = SaleReturn::on($connection)->where('sale_id', $sale->id)->where('status', 'POSTED')->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $returnLines = SaleReturnLine::on($connection)->whereIn('sale_return_id', $returns->modelKeys())->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $voided = $corrections->contains('type', 'VOID');
        $items = [];
        $returnedTotal = Quantity::of('0');
        $remainingTotal = Quantity::of('0');
        $remainingAmount = Money::of('0');
        foreach ($sourceItems->sortBy('line_no') as $source) {
            $lines = $returnLines->where('sale_item_id', $source->id);
            $returnedQty = Quantity::of('0');
            $returnedBase = Money::of('0');
            foreach ($lines as $line) {
                $returnedQty = $returnedQty->plus(Quantity::of($line->qty));
                $returnedBase = $returnedBase->plus(Money::of($line->allocated_return_amount));
            }
            $basis = $correctionLines->where('sale_item_id', $source->id)->where('correction_type', 'PRICE')->sortByDesc('basis_version')->first();
            $consumed = Quantity::of('0');
            $basisReturned = Money::of('0');
            foreach ($lines as $line) {
                if ($line->price_basis_id === $basis?->id) {
                    $consumed = $consumed->plus(Quantity::of($line->qty));
                    $basisReturned = $basisReturned->plus(Money::of($line->effective_return_amount));
                }
            }
            $basisValues = $basis ? ['id' => $basis->id, 'basis_version' => $basis->basis_version,
                'returned_qty_at_basis' => $basis->returned_qty_at_basis, 'eligible_qty' => $basis->eligible_qty,
                'original_returned_amount_at_basis' => $basis->original_returned_amount_at_basis, 'target_remaining_amount' => $basis->target_remaining_amount] : null;
            $remaining = Quantity::of($source->qty)->minus($returnedQty);
            $effective = Money::of($basis->target_remaining_amount ?? $source->line_amount)->minus($basisReturned);
            if ($remaining->isNegative() || $effective->isNegative()
                || $returnedBase->toString() !== $this->amounts->cumulative($source->qty, $source->line_amount, $returnedQty->toString())
                || $consumed->toString() !== $returnedQty->minus(Quantity::of($basis->returned_qty_at_basis ?? '0'))->toString()
                || $basisReturned->toString() !== $this->amounts->cumulative($basis->eligible_qty ?? $source->qty, $basis->target_remaining_amount ?? $source->line_amount, $consumed->toString())) {
                throw new DomainError('SALE_HISTORY_INCONSISTENT', 'Lịch sử trả hoặc giá không khớp dòng bán gốc. Cần đối soát trước khi ghi tiếp.');
            }
            $items[] = ['sale_item_id' => $source->id, 'sale_group_id' => $source->sale_group_id, 'lot_id' => $source->lot_id,
                'product_id' => $source->product_id, 'line_no' => $source->line_no, 'fifo_at' => $source->lot->fifo_at->format('Y-m-d\TH:i:s.u\Z'),
                'original_qty' => $source->qty, 'original_amount' => $source->line_amount, 'unit_price' => $source->unit_price,
                'current_unit_price' => $basis->new_unit_price ?? $source->unit_price,
                'returned_qty' => $returnedQty->toString(), 'returned_original_amount' => $returnedBase->toString(),
                'price_basis' => $basisValues, 'basis_consumed_qty' => $consumed->toString(), 'basis_returned_amount' => $basisReturned->toString(),
                'remaining_qty' => $voided ? '0.000' : $remaining->toString(), 'effective_remaining_amount' => $voided ? '0' : $effective->toString(),
                'lot_code' => $source->lot->lot_code, 'product_code' => $source->product->code, 'product_name' => $source->product->name];
            $returnedTotal = $returnedTotal->plus($returnedQty);
            if (! $voided) {
                $remainingTotal = $remainingTotal->plus($remaining);
                $remainingAmount = $remainingAmount->plus($effective);
            }
        }
        $fingerprint = $this->payloads->hash(['sale' => $sale->only(['id', 'code', 'site_id', 'shift_id', 'business_period_id', 'sale_kind',
            'customer_id', 'seller_id', 'status', 'version', 'total_qty', 'total_amount', 'preview_fingerprint', 'notes']),
            'items' => $sourceItems->map(fn (SaleItem $item): array => $item->getAttributes())->values()->all(),
            'corrections' => $corrections->map(fn (SaleCorrection $item): array => $item->getAttributes())->all(),
            'correction_lines' => $correctionLines->map(fn (SaleCorrectionLine $item): array => $item->getAttributes())->all(),
            'returns' => $returns->map(fn (SaleReturn $item): array => $item->getAttributes())->all(),
            'return_lines' => $returnLines->map(fn (SaleReturnLine $item): array => $item->getAttributes())->all()]);

        return ['source_fingerprint' => $fingerprint, 'is_voided' => $voided, 'items' => $items,
            'returned_qty' => $returnedTotal->toString(), 'remaining_qty' => $remainingTotal->toString(), 'remaining_amount' => $remainingAmount->toString(),
            'corrections' => array_values($corrections->map(fn (SaleCorrection $item): array => ['id' => $item->id, 'code' => $item->code, 'type' => $item->type,
                'posted_at' => $item->posted_at->format('Y-m-d\TH:i:s.u\Z'), 'total_revenue_delta' => $item->total_revenue_delta])->all()),
            'returns' => array_values($returns->map(fn (SaleReturn $item): array => ['id' => $item->id, 'code' => $item->code, 'posted_at' => $item->posted_at->format('Y-m-d\TH:i:s.u\Z'),
                'total_qty' => $item->total_qty, 'total_effective_amount' => $item->total_effective_amount, 'financial_status' => $item->financial_status])->all())];
    }
}
