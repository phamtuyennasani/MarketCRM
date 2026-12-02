<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransferTransitWasteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $code
 * @property string $transfer_id
 * @property string $transfer_line_id
 * @property string $lot_id
 * @property string $product_id
 * @property string $discrepancy_id
 * @property string $responsibility_site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $status
 * @property int $version
 * @property string $created_by
 * @property string $posted_by
 * @property CarbonImmutable $posted_at
 * @property string $qty
 * @property string $reason_id
 * @property string $source_fingerprint
 * @property string|null $notes
 */
class TransferTransitWaste extends CrmModel
{
    /** @use HasFactory<TransferTransitWasteFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['version' => 'integer', 'posted_at' => 'immutable_datetime', 'qty' => 'decimal:3'];
    }

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class, 'transfer_id');
    }

    /** @return BelongsTo<TransferLine, $this> */
    public function transferLine(): BelongsTo
    {
        return $this->belongsTo(TransferLine::class, 'transfer_line_id');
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

    /** @return BelongsTo<TransferDiscrepancy, $this> */
    public function discrepancy(): BelongsTo
    {
        return $this->belongsTo(TransferDiscrepancy::class, 'discrepancy_id');
    }

    /** @return BelongsTo<Site, $this> */
    public function responsibilitySite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'responsibility_site_id');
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

    /** @return BelongsTo<Reason, $this> */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(Reason::class, 'reason_id');
    }
}
