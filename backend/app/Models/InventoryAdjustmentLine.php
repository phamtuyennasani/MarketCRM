<?php

namespace App\Models;

use Database\Factories\InventoryAdjustmentLineFactory;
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
 * @property string $inventory_adjustment_id
 * @property string $before_qty
 * @property string $qty_delta
 * @property string $after_qty
 * @property string $reason_id
 * @property string $stock_count_line_id
 * @property string|null $verification_note
 */
class InventoryAdjustmentLine extends CrmModel
{
    /** @use HasFactory<InventoryAdjustmentLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'before_qty' => 'decimal:3', 'qty_delta' => 'decimal:3', 'after_qty' => 'decimal:3'];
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

    /** @return BelongsTo<InventoryAdjustment, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(InventoryAdjustment::class, 'inventory_adjustment_id');
    }

    /** @return BelongsTo<Reason, $this> */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(Reason::class, 'reason_id');
    }

    /** @return BelongsTo<StockCountLine, $this> */
    public function countLine(): BelongsTo
    {
        return $this->belongsTo(StockCountLine::class, 'stock_count_line_id');
    }
}
