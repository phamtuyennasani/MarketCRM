<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $resolution_id
 * @property string $confirmation_id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $qty
 * @property string $reason
 * @property string $closed_by
 * @property CarbonImmutable $closed_at
 */
class TransferReturnClosure extends CrmModel
{
    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'closed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<TransferResolution, $this> */
    public function resolution(): BelongsTo
    {
        return $this->belongsTo(TransferResolution::class, 'resolution_id');
    }

    /** @return BelongsTo<TransferReturnConfirmation, $this> */
    public function confirmation(): BelongsTo
    {
        return $this->belongsTo(TransferReturnConfirmation::class, 'confirmation_id');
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
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
