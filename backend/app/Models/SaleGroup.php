<?php

namespace App\Models;

use Database\Factories\SaleGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $sale_id
 * @property int $group_no
 * @property string $product_id
 * @property string $total_qty
 * @property string $unit_price
 * @property string $confirmed_amount
 * @property string $rounding_rule
 */
class SaleGroup extends CrmModel
{
    /** @use HasFactory<SaleGroupFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['group_no' => 'integer', 'total_qty' => 'decimal:3', 'unit_price' => 'decimal:4', 'confirmed_amount' => 'decimal:0'];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<SaleItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }
}
