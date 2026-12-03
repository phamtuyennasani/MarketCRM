<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $obligation_id
 * @property string $payout_intent_id
 * @property string $site_id
 * @property string $cash_session_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $cashier_id
 * @property string $request_result_id
 * @property string|null $cash_event_id
 * @property string $code
 * @property string $status
 * @property string $method
 * @property string $cash_event_type
 * @property string $beneficiary_kind
 * @property string $beneficiary_key
 * @property string|null $recipient_reference
 * @property string $delivery_reference
 * @property string $intent_amount
 * @property string $amount
 * @property string $cash_signed_amount
 * @property string $paid_before
 * @property string $paid_after
 * @property string $remaining_before
 * @property string $remaining_after
 * @property string $reserved_before
 * @property string $reserved_after
 * @property string $cash_balance_before
 * @property string $cash_balance_after
 * @property int $obligation_version_before
 * @property int $obligation_version_after
 * @property int $cash_version_before
 * @property int $cash_version_after
 * @property string $cash_sequence_before
 * @property string $cash_sequence_after
 * @property bool $remainder_not_delivered
 * @property string|null $remainder_reason
 * @property CarbonImmutable $paid_at
 * @property CarbonImmutable|null $posted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class RefundPayout extends FinancialRecord
{
    protected $table = 'refund_payouts';

    protected function casts(): array
    {
        return ['intent_amount' => 'decimal:0', 'amount' => 'decimal:0', 'cash_signed_amount' => 'decimal:0', 'paid_before' => 'decimal:0', 'paid_after' => 'decimal:0', 'remaining_before' => 'decimal:0', 'remaining_after' => 'decimal:0', 'reserved_before' => 'decimal:0', 'reserved_after' => 'decimal:0', 'cash_balance_before' => 'decimal:0', 'cash_balance_after' => 'decimal:0', 'obligation_version_before' => 'integer', 'obligation_version_after' => 'integer', 'cash_version_before' => 'integer', 'cash_version_after' => 'integer', 'cash_sequence_before' => 'string', 'cash_sequence_after' => 'string', 'remainder_not_delivered' => 'boolean', 'paid_at' => 'immutable_datetime', 'posted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        if ($this->getRawOriginal('status') === 'POSTING' && $this->status === 'POSTED') {
            $this->onlyFinancialChanges(['status', 'cash_event_id', 'posted_at']);

            return;
        }
        throw new DomainError('REFUND_PAYOUT_IMMUTABLE', 'Không sửa phiếu chi tiền đã ghi.');
    }

    /** @return BelongsTo<RefundObligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(RefundObligation::class, 'obligation_id');
    }

    /** @return BelongsTo<RefundPayoutIntent, $this> */
    public function intent(): BelongsTo
    {
        return $this->belongsTo(RefundPayoutIntent::class, 'payout_intent_id');
    }

    /** @return BelongsTo<CashSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /** @return BelongsTo<CashEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(CashEvent::class, 'cash_event_id');
    }
}
