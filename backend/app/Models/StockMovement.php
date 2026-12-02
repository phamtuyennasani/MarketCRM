<?php

namespace App\Models;

use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $event_id
 * @property string $event_type
 * @property int $line_no
 * @property string $site_id
 * @property string $location_id
 * @property string $location_type
 * @property string|null $site_location_id
 * @property string $lot_id
 * @property string $condition
 * @property string $qty_delta
 * @property string|null $shift_id
 * @property string|null $business_period_id
 */
class StockMovement extends CrmModel
{
    /** @use HasFactory<StockMovementFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'qty_delta' => 'decimal:3'];
    }

    /** @return BelongsTo<StockEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(StockEvent::class, 'event_id');
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** @return BelongsTo<BusinessPeriod, $this> */
    public function businessPeriod(): BelongsTo
    {
        return $this->belongsTo(BusinessPeriod::class);
    }
}
