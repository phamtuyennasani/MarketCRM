<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SaleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $sale_kind
 * @property string|null $customer_id
 * @property string $seller_id
 * @property string $status
 * @property int $version
 * @property CarbonImmutable $posted_at
 * @property string $total_qty
 * @property string $total_amount
 * @property string $preview_fingerprint
 * @property string|null $notes
 */
class Sale extends CrmModel
{
    /** @use HasFactory<SaleFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['posted_at' => 'immutable_datetime', 'total_qty' => 'decimal:3', 'total_amount' => 'decimal:0', 'version' => 'integer'];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** @return BelongsTo<BusinessPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(BusinessPeriod::class, 'business_period_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** @return HasMany<SaleGroup, $this> */
    public function groups(): HasMany
    {
        return $this->hasMany(SaleGroup::class);
    }

    /** @return HasMany<SaleItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }
}
