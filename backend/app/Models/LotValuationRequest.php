<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $lot_id
 * @property string $cost_version_id
 * @property string $status
 * @property int $attempts
 * @property CarbonImmutable $requested_at
 * @property CarbonImmutable|null $next_attempt_at
 * @property string|null $lease_token
 * @property CarbonImmutable|null $lease_until
 * @property string|null $last_error_code
 * @property CarbonImmutable|null $completed_at
 */
class LotValuationRequest extends CrmModel
{
    protected $table = 'lot_valuation_requests';

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'requested_at' => 'immutable_datetime', 'next_attempt_at' => 'immutable_datetime', 'lease_until' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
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
