<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $site_id
 * @property string $code
 * @property string $state
 * @property int $version
 * @property CarbonImmutable|null $proposed_cutoff_at
 * @property CarbonImmutable|null $final_cutoff_at
 * @property string|null $legacy_shift_id
 * @property string|null $legacy_business_period_id
 * @property string|null $legacy_close_snapshot_id
 * @property string|null $legacy_basis_fingerprint
 * @property string $source_note
 * @property string $created_by
 * @property string|null $frozen_by
 * @property CarbonImmutable|null $frozen_at
 * @property string|null $activation_epoch_id
 * @property string|null $activated_by
 * @property CarbonImmutable|null $activated_at
 * @property string|null $effective_business_period_id
 * @property string|null $cancelled_by
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class ReceivableCutoverBatch extends FinancialRecord
{
    protected $table = 'receivable_cutover_batches';

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'proposed_cutoff_at' => 'immutable_datetime',
            'final_cutoff_at' => 'immutable_datetime',
            'frozen_at' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        if (in_array($this->getRawOriginal('state'), ['ACTIVE', 'CANCELLED'], true)) {
            throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Đợt đã kết thúc không được sửa.');
        }
        if ($this->getRawOriginal('state') === 'LEGACY_FROZEN') {
            $this->onlyFinancialChanges(['state', 'version', 'activation_epoch_id', 'activated_by', 'activated_at', 'effective_business_period_id']);
        }
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<Shift, $this> */
    public function legacyShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'legacy_shift_id');
    }

    /** @return BelongsTo<ShiftCloseSnapshot, $this> */
    public function legacyCloseSnapshot(): BelongsTo
    {
        return $this->belongsTo(ShiftCloseSnapshot::class, 'legacy_close_snapshot_id');
    }

    /** @return BelongsTo<BusinessPeriod, $this> */
    public function effectivePeriod(): BelongsTo
    {
        return $this->belongsTo(BusinessPeriod::class, 'effective_business_period_id');
    }

    /** @return HasMany<CustomerSiteAccount, $this> */
    public function accounts(): HasMany
    {
        return $this->hasMany(CustomerSiteAccount::class, 'cutover_batch_id');
    }
}
