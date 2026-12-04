<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $site_id
 * @property string|null $reason_id
 * @property string $reason_text
 * @property string $notes
 * @property string|null $reference_adjustment_id
 * @property string $status
 * @property int $version
 * @property string $posted_by
 * @property CarbonImmutable $posted_at
 */
class AdminStockAdjustment extends CrmModel
{
    protected $table = 'admin_stock_adjustments';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'posted_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return BelongsTo<Reason, $this> */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(Reason::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return BelongsTo<AdminStockAdjustment, $this> */
    public function referenceAdjustment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reference_adjustment_id');
    }

    /** @return HasMany<AdminStockAdjustmentLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(AdminStockAdjustmentLine::class);
    }
}
