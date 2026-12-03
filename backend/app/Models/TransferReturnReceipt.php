<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $code
 * @property string $resolution_id
 * @property string $transfer_id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $receipt_ref
 * @property string $qty
 * @property string $condition
 * @property string $source_fingerprint
 * @property string $status
 * @property string $created_by
 * @property string $posted_by
 * @property int $version
 * @property CarbonImmutable $posted_at
 * @property string|null $notes
 */
class TransferReturnReceipt extends CrmModel
{
    protected function casts(): array
    {
        return ['version' => 'integer', 'qty' => 'decimal:3', 'posted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<TransferResolution, $this> */
    public function resolution(): BelongsTo
    {
        return $this->belongsTo(TransferResolution::class, 'resolution_id');
    }

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class, 'transfer_id');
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
