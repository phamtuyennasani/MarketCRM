<?php

namespace App\Models;

use Database\Factories\SaleReturnLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $sale_return_id
 * @property string $sale_id
 * @property string $site_id
 * @property string $sale_item_id
 * @property string $lot_id
 * @property string $product_id
 * @property string $location_id
 * @property int $line_no
 * @property string $disposition
 * @property string $condition
 * @property string $qty
 * @property string $original_returned_qty_before
 * @property string $original_returned_qty_after
 * @property string|null $price_basis_id
 * @property string $basis_consumed_before
 * @property string $basis_consumed_after
 * @property string $allocated_return_amount
 * @property string $effective_return_amount
 * @property string $linked_revenue_delta
 * @property string|null $waste_reason_id
 * @property string|null $notes
 */
class SaleReturnLine extends CrmModel
{
    /** @use HasFactory<SaleReturnLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'qty' => 'decimal:3', 'original_returned_qty_before' => 'decimal:3', 'original_returned_qty_after' => 'decimal:3', 'basis_consumed_before' => 'decimal:3', 'basis_consumed_after' => 'decimal:3', 'allocated_return_amount' => 'decimal:0', 'effective_return_amount' => 'decimal:0', 'linked_revenue_delta' => 'decimal:0'];
    }

    /** @return BelongsTo<SaleReturn, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class, 'sale_return_id');
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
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

    /** @return BelongsTo<StockLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
    }

    /** @return BelongsTo<SaleCorrectionLine, $this> */
    public function priceBasis(): BelongsTo
    {
        return $this->belongsTo(SaleCorrectionLine::class, 'price_basis_id');
    }

    /** @return BelongsTo<Reason, $this> */
    public function wasteReason(): BelongsTo
    {
        return $this->belongsTo(Reason::class, 'waste_reason_id');
    }
}
