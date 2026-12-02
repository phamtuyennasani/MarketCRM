<?php

namespace App\Models;

use Database\Factories\GoodsReceiptLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $id
 * @property string $goods_receipt_id
 * @property string $purchase_plan_id
 * @property string $purchase_plan_line_id
 * @property string $product_id
 * @property int $line_no
 * @property string $condition
 * @property string $accepted_qty
 * @property string $remaining_before_qty
 * @property string $over_received_qty
 * @property string|null $discrepancy_note
 */
class GoodsReceiptLine extends CrmModel
{
    /** @use HasFactory<GoodsReceiptLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['accepted_qty' => 'decimal:3', 'remaining_before_qty' => 'decimal:3', 'over_received_qty' => 'decimal:3', 'line_no' => 'integer'];
    }

    /** @return BelongsTo<GoodsReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    /** @return BelongsTo<PurchasePlanLine, $this> */
    public function planLine(): BelongsTo
    {
        return $this->belongsTo(PurchasePlanLine::class, 'purchase_plan_line_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasOne<Lot, $this> */
    public function lot(): HasOne
    {
        return $this->hasOne(Lot::class, 'origin_receipt_line_id');
    }
}
