<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\StockCountFactory;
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
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $cutoff_at
 * @property list<array<string, mixed>> $source_manifest
 * @property array<string, mixed> $cutoff_totals
 * @property string $cutoff_total_qty
 * @property string $cutoff_sales_qty
 * @property string $cutoff_sales_amount
 * @property string $cutoff_fingerprint
 * @property list<string> $attachment_ids
 * @property string|null $notes
 * @property int|null $approved_version
 * @property string|null $approved_fingerprint
 * @property string|null $cancel_reason
 * @property string|null $return_reason
 * @property string|null $submitted_by
 * @property CarbonImmutable|null $submitted_at
 * @property string|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property string|null $posting_by
 * @property CarbonImmutable|null $posting_at
 * @property string|null $posted_by
 * @property CarbonImmutable|null $posted_at
 * @property string|null $cancelled_by
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $returned_by
 * @property CarbonImmutable|null $returned_at
 */
class StockCount extends CrmModel
{
    /** @use HasFactory<StockCountFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['source_manifest' => 'array', 'cutoff_totals' => 'array', 'attachment_ids' => 'array', 'cutoff_total_qty' => 'decimal:3', 'cutoff_sales_qty' => 'decimal:3', 'cutoff_sales_amount' => 'decimal:0', 'version' => 'integer', 'approved_version' => 'integer', 'started_at' => 'immutable_datetime', 'cutoff_at' => 'immutable_datetime', 'submitted_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime', 'posting_at' => 'immutable_datetime', 'posted_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime', 'returned_at' => 'immutable_datetime'];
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
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function postingBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posting_by');
    }

    /** @return BelongsTo<User, $this> */
    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return BelongsTo<User, $this> */
    public function returnedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    /** @return HasMany<StockCountLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class, 'stock_count_id');
    }

    /** @return HasMany<StockCountPhysicalLot, $this> */
    public function physicalLots(): HasMany
    {
        return $this->hasMany(StockCountPhysicalLot::class, 'stock_count_id');
    }
}
