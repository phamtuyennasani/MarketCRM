<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $sale_id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $cash_session_id
 * @property string $sale_kind
 * @property string|null $customer_id
 * @property string|null $account_id
 * @property string|null $receipt_id
 * @property string $receipt_kind
 * @property string $total_at_checkout
 * @property string $amount_tendered
 * @property string $change_amount
 * @property string $retained_amount
 * @property string $paid_at_checkout
 * @property string $debt_added_at_checkout
 * @property string $debt_collection_amount
 * @property string $debt_before
 * @property string $debt_after
 * @property int|null $account_version_before
 * @property int|null $account_version_after
 * @property int $cash_session_version_before
 * @property int $cash_session_version_after
 * @property string $preview_fingerprint
 * @property string $request_result_id
 * @property string $actor_id
 * @property CarbonImmutable $posted_at
 * @property string $status
 * @property int $version
 * @property string|null $credit_entry_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SaleSettlementSnapshot extends FinancialRecord
{
    protected $table = 'sale_settlement_snapshots';

    protected function casts(): array
    {
        return ['total_at_checkout' => 'decimal:0', 'amount_tendered' => 'decimal:0', 'change_amount' => 'decimal:0', 'retained_amount' => 'decimal:0',
            'paid_at_checkout' => 'decimal:0', 'debt_added_at_checkout' => 'decimal:0', 'debt_collection_amount' => 'decimal:0', 'debt_before' => 'decimal:0', 'debt_after' => 'decimal:0',
            'account_version_before' => 'integer', 'account_version_after' => 'integer', 'cash_session_version_before' => 'integer', 'cash_session_version_after' => 'integer',
            'version' => 'integer', 'posted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        if ($this->getRawOriginal('status') !== 'POSTING' || $this->status !== 'POSTED') {
            throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Bản chụp chỉ hoàn tất một lần và giữ nguyên số thu tại lúc mua.');
        }
        $this->onlyFinancialChanges(['status', 'credit_entry_id']);
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    /** @return BelongsTo<PaymentReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PaymentReceipt::class, 'receipt_id');
    }

    /** @return BelongsTo<ReceivableEntry, $this> */
    public function creditEntry(): BelongsTo
    {
        return $this->belongsTo(ReceivableEntry::class, 'credit_entry_id');
    }

    /** @return HasMany<ReceivableEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(ReceivableEntry::class, 'sale_settlement_snapshot_id');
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

    /** @return BelongsTo<CashSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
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

    /** @return BelongsTo<RequestResult, $this> */
    public function requestResult(): BelongsTo
    {
        return $this->belongsTo(RequestResult::class, 'request_result_id');
    }
}
