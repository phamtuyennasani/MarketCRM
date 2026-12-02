<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $code
 * @property string $source_site_id
 * @property string $destination_site_id
 * @property string $status
 * @property int $version
 * @property string $created_by
 * @property string|null $notes
 * @property string|null $dispatch_shift_id
 * @property string|null $dispatch_business_period_id
 * @property string|null $dispatched_by
 * @property CarbonImmutable|null $dispatched_at
 * @property int|null $dispatched_version
 * @property string|null $cancelled_by
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancellation_reason
 */
class Transfer extends CrmModel
{
    /** @use HasFactory<TransferFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['version' => 'integer', 'dispatched_version' => 'integer', 'dispatched_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Site, $this> */
    public function sourceSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'source_site_id');
    }

    /** @return BelongsTo<Site, $this> */
    public function destinationSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'destination_site_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    /** @return BelongsTo<Shift, $this> */
    public function dispatchShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'dispatch_shift_id');
    }

    /** @return BelongsTo<BusinessPeriod, $this> */
    public function dispatchPeriod(): BelongsTo
    {
        return $this->belongsTo(BusinessPeriod::class, 'dispatch_business_period_id');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return HasMany<TransferLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(TransferLine::class, 'transfer_id');
    }

    /** @return HasMany<TransferReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(TransferReceipt::class, 'transfer_id');
    }

    /** @return HasMany<TransferInspection, $this> */
    public function inspections(): HasMany
    {
        return $this->hasMany(TransferInspection::class, 'transfer_id');
    }

    /** @return HasMany<TransferDiscrepancy, $this> */
    public function discrepancies(): HasMany
    {
        return $this->hasMany(TransferDiscrepancy::class, 'transfer_id');
    }

    /** @return HasMany<TransferTransitWaste, $this> */
    public function transitWastes(): HasMany
    {
        return $this->hasMany(TransferTransitWaste::class, 'transfer_id');
    }
}
