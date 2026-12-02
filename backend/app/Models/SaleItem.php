<?php

namespace App\Models;

use Database\Factories\SaleItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $sale_id
 * @property string $sale_group_id
 * @property int $line_no
 * @property string $product_id
 * @property string $lot_id
 * @property string $qty
 * @property string $unit_price
 * @property string $exact_amount
 * @property string $line_amount
 * @property string $rounding_allocation
 */
class SaleItem extends CrmModel
{
    /** @use HasFactory<SaleItemFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'qty' => 'decimal:3', 'unit_price' => 'decimal:4', 'exact_amount' => 'decimal:7', 'line_amount' => 'decimal:0', 'rounding_allocation' => 'decimal:0'];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<SaleGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(SaleGroup::class, 'sale_group_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }
}
