<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $id
 * @property string $code
 * @property string $kind
 * @property string $method
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $cash_session_id
 * @property string $sale_kind_context
 * @property string|null $sale_id
 * @property string|null $customer_id
 * @property string|null $account_id
 * @property string $amount_tendered
 * @property string $change_amount
 * @property string $retained_amount
 * @property string $debt_before
 * @property string $debt_after
 * @property int|null $account_version_before
 * @property int|null $account_version_after
 * @property CarbonImmutable $received_at
 * @property string $posted_by
 * @property CarbonImmutable $posted_at
 * @property string $status
 * @property int $version
 * @property string $request_result_id
 * @property string|null $cash_event_id
 * @property string|null $debt_entry_id
 * @property string $cash_event_type
 * @property string|null $notes
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class PaymentReceipt extends FinancialRecord
{
    protected $table = 'payment_receipts';

    protected function casts(): array
    {
        return ['amount_tendered' => 'decimal:0', 'change_amount' => 'decimal:0', 'retained_amount' => 'decimal:0', 'debt_before' => 'decimal:0',
            'debt_after' => 'decimal:0', 'account_version_before' => 'integer', 'account_version_after' => 'integer', 'version' => 'integer',
            'received_at' => 'immutable_datetime', 'posted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        if ($this->getRawOriginal('status') !== 'POSTING' || $this->status !== 'POSTED') {
            throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Phiếu thu chỉ được hoàn tất một lần, không sửa nguồn đã ghi sổ.');
        }
        $this->onlyFinancialChanges(['status', 'cash_event_id', 'debt_entry_id']);
    }

    /** @return HasMany<ReceiptComponent, $this> */
    public function components(): HasMany
    {
        return $this->hasMany(ReceiptComponent::class, 'receipt_id');
    }

    /** @return HasOne<SaleSettlementSnapshot, $this> */
    public function settlementSnapshot(): HasOne
    {
        return $this->hasOne(SaleSettlementSnapshot::class, 'receipt_id');
    }

    /** @return HasMany<ReceivableEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(ReceivableEntry::class, 'payment_receipt_id');
    }

    /** @return HasMany<CashEvent, $this> */
    public function cashEvents(): HasMany
    {
        return $this->hasMany(CashEvent::class, 'payment_receipt_id');
    }

    /** @return BelongsTo<CashEvent, $this> */
    public function cashEvent(): BelongsTo
    {
        return $this->belongsTo(CashEvent::class, 'cash_event_id');
    }

    /** @return BelongsTo<ReceivableEntry, $this> */
    public function debtEntry(): BelongsTo
    {
        return $this->belongsTo(ReceivableEntry::class, 'debt_entry_id');
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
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
