<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SaleReturnFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $sale_id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $status
 * @property int $version
 * @property string $created_by
 * @property string $posted_by
 * @property CarbonImmutable $posted_at
 * @property string $reason
 * @property string|null $notes
 * @property list<string> $attachment_ids
 * @property string $source_fingerprint
 * @property string $total_qty
 * @property string $total_original_amount
 * @property string $total_effective_amount
 * @property string $price_reversal_delta
 * @property string $financial_status
 */
class SaleReturn extends CrmModel
{
    /** @use HasFactory<SaleReturnFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['version' => 'integer', 'posted_at' => 'immutable_datetime', 'attachment_ids' => 'array', 'total_qty' => 'decimal:3', 'total_original_amount' => 'decimal:0', 'total_effective_amount' => 'decimal:0', 'price_reversal_delta' => 'decimal:0'];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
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

    /** @return HasMany<SaleReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SaleReturnLine::class, 'sale_return_id');
    }
}
