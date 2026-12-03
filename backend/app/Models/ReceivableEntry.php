<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string|null $return_financial_resolution_id
 * @property string $id
 * @property string $account_id
 * @property string $customer_id
 * @property string $site_id
 * @property string $sequence
 * @property string $entry_type
 * @property string $signed_amount
 * @property string $balance_before
 * @property string $balance_after
 * @property string $source_type
 * @property string $source_id
 * @property string $source_leg
 * @property string|null $opening_receivable_id
 * @property string|null $receivable_adjustment_id
 * @property string|null $sale_settlement_snapshot_id
 * @property string|null $payment_receipt_id
 * @property string|null $settlement_correction_id
 * @property string|null $settlement_correction_effect_id
 * @property int|null $correction_effect_no
 * @property string $actor_id
 * @property string|null $shift_id
 * @property string|null $business_period_id
 * @property CarbonImmutable $posted_at
 * @property string|null $reversal_of_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class ReceivableEntry extends FinancialRecord
{
    protected $table = 'receivable_entries';

    protected function casts(): array
    {
        return [
            'sequence' => 'string',
            'correction_effect_no' => 'integer',
            'signed_amount' => 'decimal:0',
            'balance_before' => 'decimal:0',
            'balance_after' => 'decimal:0',
            'posted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Không sửa nguồn hoặc sổ tài chính bất biến.');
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

    /** @return BelongsTo<OpeningReceivable, $this> */
    public function openingReceivable(): BelongsTo
    {
        return $this->belongsTo(OpeningReceivable::class, 'opening_receivable_id');
    }

    /** @return BelongsTo<ReceivableAdjustment, $this> */
    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(ReceivableAdjustment::class, 'receivable_adjustment_id');
    }

    /** @return BelongsTo<SaleSettlementSnapshot, $this> */
    public function settlementSnapshot(): BelongsTo
    {
        return $this->belongsTo(SaleSettlementSnapshot::class, 'sale_settlement_snapshot_id');
    }

    /** @return BelongsTo<PaymentReceipt, $this> */
    public function paymentReceipt(): BelongsTo
    {
        return $this->belongsTo(PaymentReceipt::class, 'payment_receipt_id');
    }

    /** @return BelongsTo<SettlementCorrection, $this> */
    public function settlementCorrection(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrection::class, 'settlement_correction_id');
    }

    /** @return BelongsTo<SettlementCorrectionAccountEffect, $this> */
    public function correctionEffect(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrectionAccountEffect::class, 'settlement_correction_effect_id');
    }

    /** @return BelongsTo<ReceivableEntry, $this> */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(ReceivableEntry::class, 'reversal_of_id');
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

    /** @return BelongsTo<ReturnFinancialResolution, $this> */
    public function returnResolution(): BelongsTo
    {
        return $this->belongsTo(ReturnFinancialResolution::class, 'return_financial_resolution_id');
    }
}
