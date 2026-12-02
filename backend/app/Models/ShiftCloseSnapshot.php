<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ShiftCloseSnapshotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $stock_count_id
 * @property int $stock_count_version
 * @property string $closed_by
 * @property CarbonImmutable $closed_at
 * @property CarbonImmutable $cutoff_at
 * @property CarbonImmutable $cost_snapshot_at
 * @property string $cutoff_total_qty
 * @property string $cutoff_sales_qty
 * @property string $cutoff_sales_amount
 * @property string $actual_total_qty
 * @property string $new_waste_total_qty
 * @property string $adjustment_total_qty
 * @property list<array<string, mixed>> $book_rows
 * @property list<array<string, mixed>> $actual_rows
 * @property list<array<string, mixed>>|null $physical_lots
 * @property array<string, mixed> $cutoff_totals
 * @property list<array<string, mixed>> $source_manifest
 * @property list<string> $close_event_ids
 * @property string $snapshot_fingerprint
 * @property int $version
 */
class ShiftCloseSnapshot extends CrmModel
{
    /** @use HasFactory<ShiftCloseSnapshotFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['cutoff_total_qty' => 'decimal:3', 'cutoff_sales_qty' => 'decimal:3', 'actual_total_qty' => 'decimal:3', 'new_waste_total_qty' => 'decimal:3', 'adjustment_total_qty' => 'decimal:3', 'closed_at' => 'immutable_datetime', 'cutoff_at' => 'immutable_datetime', 'cost_snapshot_at' => 'immutable_datetime', 'book_rows' => 'array', 'actual_rows' => 'array', 'physical_lots' => 'array', 'cutoff_totals' => 'array', 'source_manifest' => 'array', 'close_event_ids' => 'array', 'cutoff_sales_amount' => 'decimal:0', 'stock_count_version' => 'integer', 'version' => 'integer'];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    /** @return BelongsTo<BusinessPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(BusinessPeriod::class, 'business_period_id');
    }

    /** @return BelongsTo<StockCount, $this> */
    public function count(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<ShiftCloseCostLot, $this> */
    public function costLots(): HasMany
    {
        return $this->hasMany(ShiftCloseCostLot::class, 'shift_close_snapshot_id');
    }
}
