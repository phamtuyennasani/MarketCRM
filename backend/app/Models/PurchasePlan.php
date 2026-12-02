<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PurchasePlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $supplier_id
 * @property string $site_id
 * @property CarbonImmutable $expected_date
 * @property string $status
 * @property string|null $notes
 * @property int $version
 * @property string $created_by
 * @property string|null $sent_by
 * @property CarbonImmutable|null $sent_at
 * @property string|null $closed_by
 * @property CarbonImmutable|null $closed_at
 * @property string|null $close_reason
 * @property string|null $cancelled_by
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property CarbonImmutable|null $completed_at
 */
class PurchasePlan extends CrmModel
{
    /** @use HasFactory<PurchasePlanFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['expected_date' => 'immutable_date', 'sent_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime', 'version' => 'integer'];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<PurchasePlanLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchasePlanLine::class);
    }

    /** @return HasMany<GoodsReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }
}
