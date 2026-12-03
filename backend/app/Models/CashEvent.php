<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string|null $refund_payout_id
 * @property string|null $cash_fund_movement_id
 * @property string $id
 * @property string $cash_session_id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $sequence
 * @property string $event_type
 * @property string $signed_amount
 * @property string $source_type
 * @property string $source_id
 * @property string|null $cash_source_use_id
 * @property string|null $payment_receipt_id
 * @property string $actor_id
 * @property CarbonImmutable $event_at
 * @property CarbonImmutable $posted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class CashEvent extends FinancialRecord
{
    protected $table = 'cash_events';

    protected function casts(): array
    {
        return [
            'sequence' => 'string',
            'signed_amount' => 'decimal:0',
            'event_at' => 'immutable_datetime',
            'posted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Không sửa nguồn hoặc sổ tài chính bất biến.');
    }

    /** @return BelongsTo<CashSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    /** @return BelongsTo<CashSourceUse, $this> */
    public function sourceUse(): BelongsTo
    {
        return $this->belongsTo(CashSourceUse::class, 'cash_source_use_id');
    }

    /** @return BelongsTo<PaymentReceipt, $this> */
    public function paymentReceipt(): BelongsTo
    {
        return $this->belongsTo(PaymentReceipt::class, 'payment_receipt_id');
    }

    /** @return BelongsTo<CashFundMovement, $this> */
    public function cashFundMovement(): BelongsTo
    {
        return $this->belongsTo(CashFundMovement::class, 'cash_fund_movement_id');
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

    /** @return BelongsTo<RefundPayout, $this> */
    public function refundPayout(): BelongsTo
    {
        return $this->belongsTo(RefundPayout::class, 'refund_payout_id');
    }
}
