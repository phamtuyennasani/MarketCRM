<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $code
 * @property string $type
 * @property string $transfer_id
 * @property string $transfer_line_id
 * @property string $discrepancy_id
 * @property string $lot_id
 * @property string $product_id
 * @property string $source_site_id
 * @property string $destination_site_id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $qty
 * @property string $received_qty
 * @property string $reserved_qty
 * @property string $released_qty
 * @property string $status
 * @property string $created_by
 * @property string $handed_over_by
 * @property string $reason
 * @property string $discrepancy_type
 * @property int $version
 */
class TransferResolution extends CrmModel
{
    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'received_qty' => 'decimal:3', 'reserved_qty' => 'decimal:3', 'released_qty' => 'decimal:3', 'version' => 'integer'];
    }

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class, 'transfer_id');
    }

    /** @return BelongsTo<TransferLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(TransferLine::class, 'transfer_line_id');
    }

    /** @return BelongsTo<TransferDiscrepancy, $this> */
    public function discrepancy(): BelongsTo
    {
        return $this->belongsTo(TransferDiscrepancy::class, 'discrepancy_id');
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** @return BelongsTo<Site, $this> */
    public function sourceSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'source_site_id');
    }

    /** @return BelongsTo<Site, $this> */
    public function destinationSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'destination_site_id');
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

    /** @return HasMany<TransferReturnReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(TransferReturnReceipt::class, 'resolution_id');
    }

    /** @return HasMany<TransferReturnConfirmation, $this> */
    public function confirmations(): HasMany
    {
        return $this->hasMany(TransferReturnConfirmation::class, 'resolution_id');
    }

    /** @return HasOne<TransferReturnClosure, $this> */
    public function closure(): HasOne
    {
        return $this->hasOne(TransferReturnClosure::class, 'resolution_id');
    }
}
