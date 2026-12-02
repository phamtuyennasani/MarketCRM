<?php

namespace App\Models;

use Database\Factories\SaleCorrectionLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $sale_correction_id
 * @property string $correction_type
 * @property string $sale_id
 * @property string $sale_group_id
 * @property string $sale_item_id
 * @property string $lot_id
 * @property string $product_id
 * @property int $line_no
 * @property int|null $basis_version
 * @property string|null $previous_basis_id
 * @property string|null $returned_qty_at_basis
 * @property string|null $eligible_qty
 * @property string|null $original_returned_amount_at_basis
 * @property string|null $effective_remaining_before
 * @property string|null $target_remaining_amount
 * @property string|null $new_unit_price
 * @property string|null $exact_amount
 * @property string|null $rounding_allocation
 * @property string|null $amount_delta
 * @property string|null $qty
 * @property string|null $allocated_original_amount
 * @property string|null $effective_void_amount
 * @property string|null $linked_void_delta
 * @property string|null $price_basis_id
 */
class SaleCorrectionLine extends CrmModel
{
    /** @use HasFactory<SaleCorrectionLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'basis_version' => 'integer', 'returned_qty_at_basis' => 'decimal:3', 'eligible_qty' => 'decimal:3', 'original_returned_amount_at_basis' => 'decimal:0', 'effective_remaining_before' => 'decimal:0', 'target_remaining_amount' => 'decimal:0', 'new_unit_price' => 'decimal:4', 'exact_amount' => 'decimal:7', 'rounding_allocation' => 'decimal:0', 'amount_delta' => 'decimal:0', 'qty' => 'decimal:3', 'allocated_original_amount' => 'decimal:0', 'effective_void_amount' => 'decimal:0', 'linked_void_delta' => 'decimal:0'];
    }

    /** @return BelongsTo<SaleCorrection, $this> */
    public function correction(): BelongsTo
    {
        return $this->belongsTo(SaleCorrection::class, 'sale_correction_id');
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    /** @return BelongsTo<SaleGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(SaleGroup::class, 'sale_group_id');
    }

    /** @return BelongsTo<SaleItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class, 'sale_item_id');
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** @return BelongsTo<SaleCorrectionLine, $this> */
    public function previousBasis(): BelongsTo
    {
        return $this->belongsTo(SaleCorrectionLine::class, 'previous_basis_id');
    }

    /** @return BelongsTo<SaleCorrectionLine, $this> */
    public function priceBasis(): BelongsTo
    {
        return $this->belongsTo(SaleCorrectionLine::class, 'price_basis_id');
    }
}
