<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransferReceiptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $code
 * @property string $transfer_id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $status
 * @property int $version
 * @property string $created_by
 * @property string $posted_by
 * @property CarbonImmutable $posted_at
 * @property string $source_fingerprint
 * @property string|null $notes
 * @property string $receipt_ref
 * @property bool $inspection_completed
 * @property string $total_declared_qty
 * @property string $total_accepted_qty
 * @property string $total_excess_qty
 */
class TransferReceipt extends CrmModel
{
    /** @use HasFactory<TransferReceiptFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['version' => 'integer', 'posted_at' => 'immutable_datetime', 'inspection_completed' => 'boolean', 'total_declared_qty' => 'decimal:3', 'total_accepted_qty' => 'decimal:3', 'total_excess_qty' => 'decimal:3'];
    }

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class, 'transfer_id');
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

    /** @return HasMany<TransferReceiptLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(TransferReceiptLine::class, 'transfer_receipt_id');
    }
}
