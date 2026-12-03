<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $obligation_id
 * @property string $site_id
 * @property string $cash_session_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $cashier_id
 * @property string $created_by
 * @property string $create_request_result_id
 * @property string|null $cancelled_by
 * @property string|null $finalized_by
 * @property string|null $finalize_request_result_id
 * @property string|null $payout_id
 * @property string $code
 * @property string $status
 * @property string $beneficiary_kind
 * @property string $beneficiary_key
 * @property string|null $recipient_reference
 * @property string $delivery_reference
 * @property string $amount
 * @property string $created_reserved_before
 * @property string $created_reserved_after
 * @property string|null $finalized_reserved_before
 * @property string|null $finalized_reserved_after
 * @property int $version
 * @property int $created_obligation_version_before
 * @property int $created_obligation_version_after
 * @property int|null $finalized_obligation_version_before
 * @property int|null $finalized_obligation_version_after
 * @property bool|null $confirmed_not_delivered
 * @property string|null $finalization_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $finalized_at
 */
class RefundPayoutIntent extends FinancialRecord
{
    protected $table = 'refund_payout_intents';

    protected function casts(): array
    {
        return ['amount' => 'decimal:0', 'created_reserved_before' => 'decimal:0', 'created_reserved_after' => 'decimal:0', 'finalized_reserved_before' => 'decimal:0', 'finalized_reserved_after' => 'decimal:0', 'version' => 'integer', 'created_obligation_version_before' => 'integer', 'created_obligation_version_after' => 'integer', 'finalized_obligation_version_before' => 'integer', 'finalized_obligation_version_after' => 'integer', 'confirmed_not_delivered' => 'boolean', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime', 'finalized_at' => 'immutable_datetime'];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        if ($this->getRawOriginal('status') === 'PENDING_CONFIRMATION'
            && in_array($this->status, ['POSTED', 'CANCELLED'], true)
            && $this->version === (int) $this->getRawOriginal('version') + 1) {
            $this->onlyFinancialChanges(['status', 'version', 'payout_id', 'finalized_by', 'cancelled_by', 'finalize_request_result_id', 'finalized_at',
                'finalized_obligation_version_before', 'finalized_obligation_version_after', 'finalized_reserved_before', 'finalized_reserved_after',
                'confirmed_not_delivered', 'finalization_reason']);

            return;
        }
        throw new DomainError('PAYOUT_INTENT_IMMUTABLE', 'Không sửa lần giao tiền hoặc mở lại lần đã xác minh.');
    }

    /** @return BelongsTo<RefundObligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(RefundObligation::class, 'obligation_id');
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

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return BelongsTo<RefundPayout, $this> */
    public function payout(): BelongsTo
    {
        return $this->belongsTo(RefundPayout::class, 'payout_id');
    }
}
