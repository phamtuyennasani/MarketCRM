<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\BusinessPeriodFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $label
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $end_date
 * @property string $timezone
 * @property string $status
 * @property int $version
 * @property string $created_by
 * @property string|null $activated_by
 * @property string|null $closed_by
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $closed_at
 */
class BusinessPeriod extends CrmModel
{
    /** @use HasFactory<BusinessPeriodFactory> */
    use HasFactory;

    protected $hidden = ['active_slot', 'live_start_date'];

    protected function casts(): array
    {
        return ['start_date' => 'immutable_date', 'end_date' => 'immutable_date', 'version' => 'integer', 'activated_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }

    /** @return HasMany<BusinessPeriodSite, $this> */
    public function sites(): HasMany
    {
        return $this->hasMany(BusinessPeriodSite::class);
    }

    /** @return HasMany<BusinessPeriodSite, $this> */
    public function participants(): HasMany
    {
        return $this->sites();
    }

    /** @return HasMany<Shift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }
}
