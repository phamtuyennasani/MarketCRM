<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\StockConditionChangeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $status
 * @property int $version
 * @property string $created_by
 * @property string $posted_by
 * @property CarbonImmutable $posted_at
 * @property string|null $notes
 * @property string $from_condition
 * @property string $to_condition
 * @property string $reason
 * @property string $total_qty
 * @property list<string> $attachment_ids
 */
class StockConditionChange extends CrmModel
{
    /** @use HasFactory<StockConditionChangeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['total_qty' => 'decimal:3', 'posted_at' => 'immutable_datetime', 'version' => 'integer', 'attachment_ids' => 'array'];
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

    /** @return HasMany<StockConditionChangeLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockConditionChangeLine::class, 'stock_condition_change_id');
    }
}
