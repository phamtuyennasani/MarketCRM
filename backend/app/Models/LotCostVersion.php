<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\LotCostVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $lot_id
 * @property string $unit_cost
 * @property int $version
 * @property string $recorded_by
 * @property CarbonImmutable $recorded_at
 * @property string $reason
 */
class LotCostVersion extends CrmModel
{
    /** @use HasFactory<LotCostVersionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['unit_cost' => 'decimal:4', 'version' => 'integer', 'recorded_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }
}
