<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransferDiscrepancyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $transfer_id
 * @property string $transfer_line_id
 * @property string $lot_id
 * @property string $product_id
 * @property int $line_no
 * @property string $destination_site_id
 * @property string $type
 * @property string|null $transfer_receipt_line_id
 * @property string|null $transfer_inspection_line_id
 * @property string $declared_qty
 * @property string $unresolved_qty
 * @property string $status
 * @property string|null $observed_location
 * @property string $reason
 * @property string $created_by
 * @property string $shift_id
 * @property string $business_period_id
 * @property int $version
 */
class TransferDiscrepancy extends CrmModel
{
    /** @use HasFactory<TransferDiscrepancyFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'declared_qty' => 'decimal:3', 'unresolved_qty' => 'decimal:3', 'version' => 'integer'];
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

    /** @return BelongsTo<Site, $this> */
    public function destinationSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'destination_site_id');
    }

    /** @return BelongsTo<TransferReceiptLine, $this> */
    public function receiptLine(): BelongsTo
    {
        return $this->belongsTo(TransferReceiptLine::class, 'transfer_receipt_line_id');
    }

    /** @return BelongsTo<TransferInspectionLine, $this> */
    public function inspectionLine(): BelongsTo
    {
        return $this->belongsTo(TransferInspectionLine::class, 'transfer_inspection_line_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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

    /** @return HasMany<TransferDiscrepancyLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(TransferDiscrepancyLink::class, 'transfer_discrepancy_id');
    }
}
