<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\BusinessPeriodSiteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $business_period_id
 * @property string $site_id
 * @property string $participation_status
 * @property string|null $skip_reason
 * @property string|null $skipped_by
 * @property CarbonImmutable|null $skipped_at
 */
class BusinessPeriodSite extends CrmModel
{
    /** @use HasFactory<BusinessPeriodSiteFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['skipped_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<BusinessPeriod, $this> */
    public function businessPeriod(): BelongsTo
    {
        return $this->belongsTo(BusinessPeriod::class);
    }

    /** @return BelongsTo<BusinessPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->businessPeriod();
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
