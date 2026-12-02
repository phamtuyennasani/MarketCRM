<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SaleCorrectionFactory;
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
 * @property string $type
 * @property string $status
 * @property int $version
 * @property string $created_by
 * @property string|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property string $posted_by
 * @property CarbonImmutable $posted_at
 * @property string $reason
 * @property string|null $notes
 * @property string $source_fingerprint
 * @property list<array<string, mixed>> $groups_snapshot
 * @property bool|null $confirmed_not_delivered
 * @property string $affected_qty
 * @property string $total_revenue_delta
 * @property string|null $base_void_amount
 * @property string|null $effective_void_amount
 * @property string|null $linked_void_delta
 */
class SaleCorrection extends CrmModel
{
    /** @use HasFactory<SaleCorrectionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['version' => 'integer', 'approved_at' => 'immutable_datetime', 'posted_at' => 'immutable_datetime', 'groups_snapshot' => 'array', 'confirmed_not_delivered' => 'boolean', 'affected_qty' => 'decimal:3', 'total_revenue_delta' => 'decimal:0', 'base_void_amount' => 'decimal:0', 'effective_void_amount' => 'decimal:0', 'linked_void_delta' => 'decimal:0'];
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
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return HasMany<SaleCorrectionLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SaleCorrectionLine::class, 'sale_correction_id');
    }
}
