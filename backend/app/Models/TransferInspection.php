<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransferInspectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $code
 * @property string $transfer_id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $status
 * @property int $version
 * @property string $created_by
 * @property string $posted_by
 * @property CarbonImmutable $posted_at
 * @property string $source_fingerprint
 * @property string|null $notes
 * @property list<array<string, mixed>> $source_manifest
 */
class TransferInspection extends CrmModel
{
    /** @use HasFactory<TransferInspectionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['version' => 'integer', 'posted_at' => 'immutable_datetime', 'source_manifest' => 'array'];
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

    /** @return HasMany<TransferInspectionLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(TransferInspectionLine::class, 'transfer_inspection_id');
    }
}
