<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $code
 * @property string $compensation_id
 * @property string $transfer_id
 * @property string $stage
 * @property string $status
 * @property int $version
 * @property string $source_confirmation_id
 * @property string $destination_confirmation_id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $qty
 * @property string $condition
 * @property string $created_by
 * @property string $posted_by
 * @property CarbonImmutable $posted_at
 * @property string $source_endpoint
 * @property string $destination_endpoint
 * @property string|null $source_site_id
 * @property string|null $destination_site_id
 * @property string|null $receipt_condition
 * @property string|null $required_mode
 * @property string $posting_confirmation_id
 * @property string $posting_endpoint
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TransferCompensationPosting extends CrmModel
{
    protected $table = 'transfer_compensation_postings';

    protected function casts(): array
    {
        return ['version' => 'integer', 'qty' => 'decimal:3', 'posted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<TransferCompensation, $this> */
    public function compensation(): BelongsTo
    {
        return $this->belongsTo(TransferCompensation::class, 'compensation_id');
    }

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class, 'transfer_id');
    }

    /** @return BelongsTo<TransferCompensationConfirmation, $this> */
    public function sourceConfirmation(): BelongsTo
    {
        return $this->belongsTo(TransferCompensationConfirmation::class, 'source_confirmation_id');
    }

    /** @return BelongsTo<TransferCompensationConfirmation, $this> */
    public function destinationConfirmation(): BelongsTo
    {
        return $this->belongsTo(TransferCompensationConfirmation::class, 'destination_confirmation_id');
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
}
