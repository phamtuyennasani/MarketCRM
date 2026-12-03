<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $mode
 * @property string $transfer_id
 * @property string $transfer_line_id
 * @property string $discrepancy_id
 * @property string $lot_id
 * @property string $product_id
 * @property string $source_site_id
 * @property string $destination_site_id
 * @property string $site_id
 * @property string|null $correction_of_line_id
 * @property string $qty
 * @property string $receipt_condition
 * @property int $plan_version
 * @property int $version
 * @property string $status
 * @property list<array{code: string, endpoint: string, site_id: string, message: string}> $wait_reasons
 * @property string $created_by
 * @property string $reason
 * @property string|null $applied_by
 * @property CarbonImmutable|null $applied_at
 * @property array<string, mixed>|null $posting_snapshot
 * @property string|null $cancelled_by
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property string $discrepancy_type
 * @property string $correction_condition
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TransferCompensation extends CrmModel
{
    protected $table = 'transfer_compensations';

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'plan_version' => 'integer', 'version' => 'integer',
            'wait_reasons' => 'array', 'posting_snapshot' => 'array', 'applied_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];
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

    /** @return BelongsTo<InventoryAdjustmentLine, $this> */
    public function correctionOfLine(): BelongsTo
    {
        return $this->belongsTo(InventoryAdjustmentLine::class, 'correction_of_line_id');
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

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function applier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return HasMany<TransferCompensationConfirmation, $this> */
    public function confirmations(): HasMany
    {
        return $this->hasMany(TransferCompensationConfirmation::class, 'compensation_id');
    }

    /** @return HasMany<TransferCompensationPosting, $this> */
    public function postings(): HasMany
    {
        return $this->hasMany(TransferCompensationPosting::class, 'compensation_id');
    }
}
