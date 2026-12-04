<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\GoodsReceiptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $purchase_plan_id
 * @property string $site_id
 * @property string|null $shift_id
 * @property string|null $business_period_id
 * @property string $received_by
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable $posted_at
 * @property string $status
 * @property string $receipt_channel
 * @property string|null $delivery_ref
 * @property int $plan_version_before
 * @property int $version
 * @property string $total_qty
 * @property bool $has_discrepancy
 * @property string|null $notes
 */
class GoodsReceipt extends CrmModel
{
    /** @use HasFactory<GoodsReceiptFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['received_at' => 'immutable_datetime', 'posted_at' => 'immutable_datetime', 'total_qty' => 'decimal:3', 'version' => 'integer', 'plan_version_before' => 'integer', 'has_discrepancy' => 'boolean'];
    }

    /** @return BelongsTo<PurchasePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PurchasePlan::class, 'purchase_plan_id');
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

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** @return HasMany<GoodsReceiptLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class);
    }

    /** @return BelongsToMany<Attachment, $this> */
    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(Attachment::class, 'goods_receipt_attachments')->withPivot('created_at');
    }
}
