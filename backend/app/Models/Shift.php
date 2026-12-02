<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $site_id
 * @property string $business_period_id
 * @property string $operating_mode
 * @property string $status
 * @property string $responsible_user_id
 * @property string $opened_by
 * @property string|null $closed_by
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $closed_at
 * @property int $version
 */
class Shift extends CrmModel
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory;

    protected $hidden = ['active_site_id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'opened_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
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

    /** @return BelongsTo<User, $this> */
    public function responsibleUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }
}
