<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $request_id
 * @property string $lot_id
 * @property string $cost_version_id
 * @property int $cost_version_number
 * @property string $unit_cost_snapshot
 * @property CarbonImmutable $cost_recorded_at
 * @property CarbonImmutable $data_as_of
 * @property string $source_fingerprint
 * @property array<string, mixed> $totals
 * @property CarbonImmutable $completed_at
 */
class LotValuationRun extends CrmModel
{
    protected $table = 'lot_valuation_runs';

    protected function casts(): array
    {
        return ['cost_version_number' => 'integer', 'unit_cost_snapshot' => 'decimal:4', 'cost_recorded_at' => 'immutable_datetime', 'data_as_of' => 'immutable_datetime', 'totals' => 'array', 'completed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }

    /** @return BelongsTo<LotValuationRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(LotValuationRequest::class, 'request_id');
    }

    /** @return BelongsTo<LotCostVersion, $this> */
    public function costVersion(): BelongsTo
    {
        return $this->belongsTo(LotCostVersion::class, 'cost_version_id');
    }
}
