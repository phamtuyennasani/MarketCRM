<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $account_id
 * @property string $customer_id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $signed_amount
 * @property string $reason
 * @property string $source_reference
 * @property string $status
 * @property string $approver_id
 * @property CarbonImmutable $approved_at
 * @property string $posted_by
 * @property CarbonImmutable $posted_at
 * @property string|null $request_result_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class ReceivableAdjustment extends FinancialRecord
{
    protected $table = 'receivable_adjustments';

    protected function casts(): array
    {
        return [
            'signed_amount' => 'decimal:0',
            'approved_at' => 'immutable_datetime',
            'posted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        if ($this->getRawOriginal('status') !== 'POSTING' || $this->status !== 'POSTED') {
            throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Nguồn chỉ được hoàn tất POSTING sang POSTED một lần.');
        }
        $this->onlyFinancialChanges(['status']);
    }

    /** @return BelongsTo<CustomerSiteAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerSiteAccount::class, 'account_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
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

    /** @return HasMany<ReceivableEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(ReceivableEntry::class, 'receivable_adjustment_id');
    }
}
