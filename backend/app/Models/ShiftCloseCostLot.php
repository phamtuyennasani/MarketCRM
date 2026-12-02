<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ShiftCloseCostLotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $shift_close_snapshot_id
 * @property string $lot_id
 * @property string $cost_status
 * @property string|null $cost_version_id
 * @property int|null $cost_version_number
 * @property CarbonImmutable|null $cost_recorded_at
 */
class ShiftCloseCostLot extends CrmModel
{
    /** @use HasFactory<ShiftCloseCostLotFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['cost_version_number' => 'integer', 'cost_recorded_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ShiftCloseSnapshot, $this> */
    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(ShiftCloseSnapshot::class, 'shift_close_snapshot_id');
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }

    /** @return BelongsTo<LotCostVersion, $this> */
    public function costVersion(): BelongsTo
    {
        return $this->belongsTo(LotCostVersion::class, 'cost_version_id');
    }
}
