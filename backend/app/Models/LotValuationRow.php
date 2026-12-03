<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $run_id
 * @property string $lot_id
 * @property string $movement_id
 * @property string $event_id
 * @property string $site_id
 * @property string $location_id
 * @property string $location_type
 * @property string $condition
 * @property string|null $shift_id
 * @property string|null $business_period_id
 * @property string $qty_delta
 * @property string $exact_amount7
 * @property string $unit_cost_snapshot
 * @property string $event_type
 * @property string $source_document_type
 * @property string $source_document_id
 * @property CarbonImmutable $posted_at
 * @property string $classification
 */
class LotValuationRow extends CrmModel
{
    protected $table = 'lot_valuation_rows';

    protected function casts(): array
    {
        return ['qty_delta' => 'decimal:3', 'exact_amount7' => 'decimal:7', 'unit_cost_snapshot' => 'decimal:4', 'posted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<LotValuationRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(LotValuationRun::class, 'run_id');
    }

    /** @return BelongsTo<StockMovement, $this> */
    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'movement_id');
    }
}
