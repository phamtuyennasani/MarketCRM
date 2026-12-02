<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PurchasePlanLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $purchase_plan_id
 * @property string $product_id
 * @property int $line_no
 * @property CarbonImmutable $expected_date
 * @property string $planned_qty
 * @property string $received_qty
 * @property string|null $optional_expected_cost
 * @property string|null $proposed_sale_price
 * @property string|null $notes
 */
class PurchasePlanLine extends CrmModel
{
    /** @use HasFactory<PurchasePlanLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['expected_date' => 'immutable_date', 'planned_qty' => 'decimal:3', 'received_qty' => 'decimal:3', 'optional_expected_cost' => 'decimal:4', 'proposed_sale_price' => 'decimal:4', 'line_no' => 'integer'];
    }

    /** @return BelongsTo<PurchasePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PurchasePlan::class, 'purchase_plan_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<GoodsReceiptLine, $this> */
    public function receiptLines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class, 'purchase_plan_line_id');
    }
}
