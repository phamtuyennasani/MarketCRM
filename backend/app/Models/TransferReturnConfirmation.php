<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $resolution_id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $source_fingerprint
 * @property string $received_qty
 * @property string $reserved_qty
 * @property string $confirmed_by
 * @property string $proof_note
 * @property int $resolution_version
 * @property int $shift_version
 * @property CarbonImmutable $confirmed_at
 */
class TransferReturnConfirmation extends CrmModel
{
    protected function casts(): array
    {
        return ['resolution_version' => 'integer', 'shift_version' => 'integer', 'received_qty' => 'decimal:3', 'reserved_qty' => 'decimal:3', 'confirmed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<TransferResolution, $this> */
    public function resolution(): BelongsTo
    {
        return $this->belongsTo(TransferResolution::class, 'resolution_id');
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

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
