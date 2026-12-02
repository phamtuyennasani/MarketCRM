<?php

namespace App\Models;

use Database\Factories\StockConditionChangeLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $site_id
 * @property string $location_id
 * @property string $lot_id
 * @property string $product_id
 * @property int $line_no
 * @property string|null $notes
 * @property string $stock_condition_change_id
 * @property string $qty
 * @property string $from_before_qty
 * @property string $from_after_qty
 * @property string $to_before_qty
 * @property string $to_after_qty
 */
class StockConditionChangeLine extends CrmModel
{
    /** @use HasFactory<StockConditionChangeLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'qty' => 'decimal:3', 'from_before_qty' => 'decimal:3', 'from_after_qty' => 'decimal:3', 'to_before_qty' => 'decimal:3', 'to_after_qty' => 'decimal:3'];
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

    /** @return BelongsTo<StockConditionChange, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(StockConditionChange::class, 'stock_condition_change_id');
    }
}
