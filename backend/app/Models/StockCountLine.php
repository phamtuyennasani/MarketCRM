<?php

namespace App\Models;

use Database\Factories\StockCountLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $site_id
 * @property string $location_id
 * @property string $lot_id
 * @property string $product_id
 * @property int $line_no
 * @property string $condition
 * @property string|null $notes
 * @property string $stock_count_id
 * @property string $book_qty
 * @property string|null $book_balance_id
 * @property int|null $book_balance_version
 * @property string|null $actual_qty
 * @property string $new_waste_qty
 * @property string $expected_qty
 * @property string|null $adjustment_qty
 * @property string|null $waste_reason_id
 * @property string|null $adjustment_reason_id
 * @property string|null $verification_note
 */
class StockCountLine extends CrmModel
{
    /** @use HasFactory<StockCountLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'book_qty' => 'decimal:3', 'actual_qty' => 'decimal:3', 'new_waste_qty' => 'decimal:3', 'expected_qty' => 'decimal:3', 'adjustment_qty' => 'decimal:3', 'book_balance_version' => 'integer'];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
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

    /** @return BelongsTo<StockCount, $this> */
    public function count(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
    }

    /** @return BelongsTo<StockBalance, $this> */
    public function bookBalance(): BelongsTo
    {
        return $this->belongsTo(StockBalance::class, 'book_balance_id');
    }

    /** @return BelongsTo<Reason, $this> */
    public function wasteReason(): BelongsTo
    {
        return $this->belongsTo(Reason::class, 'waste_reason_id');
    }

    /** @return BelongsTo<Reason, $this> */
    public function adjustmentReason(): BelongsTo
    {
        return $this->belongsTo(Reason::class, 'adjustment_reason_id');
    }
}
