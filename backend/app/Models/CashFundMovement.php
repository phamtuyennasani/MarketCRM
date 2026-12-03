<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $code
 * @property string $site_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $cash_session_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $movement_kind
 * @property string $destination_type
 * @property string $giver_id
 * @property string $recipient_id
 * @property string $amount
 * @property string $reason
 * @property string $created_by
 * @property string $create_request_result_id
 * @property array<string,mixed> $create_manifest
 * @property string $status
 * @property int $version
 * @property string|null $finalized_by
 * @property CarbonImmutable|null $finalized_at
 * @property string|null $finalize_request_result_id
 * @property array<string,mixed>|null $finalization_manifest
 * @property string|null $finalization_reason
 * @property string|null $cancelled_by
 * @property bool|null $confirmed_not_delivered
 * @property bool|null $remainder_not_delivered
 * @property string|null $actual_amount
 * @property string|null $confirmed_by
 * @property CarbonImmutable|null $confirmed_at
 * @property string|null $cash_event_id
 * @property string|null $cash_signed_amount
 * @property string $cash_event_type
 * @property string|null $cash_balance_before
 * @property string|null $cash_balance_after
 * @property int|null $cash_version_before
 * @property int|null $cash_version_after
 * @property string|null $cash_sequence_before
 * @property string|null $cash_sequence_after
 */
class CashFundMovement extends FinancialRecord
{
    protected $table = 'cash_fund_movements';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'amount' => 'decimal:0',
            'create_manifest' => 'array',
            'version' => 'integer',
            'finalized_at' => 'immutable_datetime',
            'finalization_manifest' => 'array',
            'confirmed_not_delivered' => 'boolean',
            'remainder_not_delivered' => 'boolean',
            'actual_amount' => 'decimal:0',
            'confirmed_at' => 'immutable_datetime',
            'cash_signed_amount' => 'decimal:0',
            'cash_balance_before' => 'decimal:0',
            'cash_balance_after' => 'decimal:0',
            'cash_version_before' => 'integer',
            'cash_version_after' => 'integer',
            'cash_sequence_before' => 'string',
            'cash_sequence_after' => 'string',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        $terminal = ['finalized_by', 'finalized_at', 'finalize_request_result_id', 'finalization_manifest', 'finalization_reason'];
        if ($this->getRawOriginal('status') === 'PENDING_CONFIRMATION' && $this->status === 'POSTING' && $this->version === 1) {
            $this->onlyFinancialChanges([...$terminal, 'status', 'actual_amount', 'remainder_not_delivered', 'confirmed_by', 'confirmed_at', 'cash_signed_amount', 'cash_balance_before', 'cash_balance_after', 'cash_version_before', 'cash_version_after', 'cash_sequence_before', 'cash_sequence_after']);

            return;
        }
        if ($this->getRawOriginal('status') === 'PENDING_CONFIRMATION' && $this->status === 'CANCELLED' && $this->version === 2) {
            $this->onlyFinancialChanges([...$terminal, 'status', 'version', 'cancelled_by', 'confirmed_not_delivered']);

            return;
        }
        if ($this->getRawOriginal('status') === 'POSTING' && $this->status === 'POSTED' && $this->version === 2) {
            $this->onlyFinancialChanges(['status', 'version', 'cash_event_id']);

            return;
        }
        throw new DomainError('CASH_FUND_MOVEMENT_IMMUTABLE', 'Giữ nguyên nguồn giao tiền và kết quả xác nhận.');
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<CashSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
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
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'giver_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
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

    /** @return BelongsTo<CashEvent, $this> */
    public function cashEvent(): BelongsTo
    {
        return $this->belongsTo(CashEvent::class, 'cash_event_id');
    }
}
