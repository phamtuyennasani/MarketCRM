<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $id
 * @property string $code
 * @property string $root_id
 * @property string $receipt_id
 * @property string $site_id
 * @property string $kind
 * @property string $receipt_kind
 * @property string|null $sale_id
 * @property int $source_version
 * @property int|null $result_source_version
 * @property string|null $previous_correction_id
 * @property int $version
 * @property string $status
 * @property string $original_shift_id
 * @property string $origin_period_id
 * @property string $original_cash_session_id
 * @property string $expected_shift_id
 * @property string|null $posting_shift_id
 * @property string|null $posting_period_id
 * @property string|null $posting_cash_session_id
 * @property array<string,mixed> $normalized_requested_changes
 * @property array<string,mixed> $before_manifest
 * @property array<string,mixed>|null $after_manifest
 * @property string $before_fingerprint
 * @property string $requested_by
 * @property CarbonImmutable $requested_at
 * @property string $request_reason
 * @property array<int,mixed> $evidence_refs
 * @property string $create_request_result_id
 * @property string|null $amount_tendered_before
 * @property string|null $amount_tendered_after
 * @property string|null $change_before
 * @property string|null $change_after
 * @property string|null $retained_before
 * @property string|null $retained_after
 * @property string|null $current_sale_before
 * @property string|null $current_sale_after
 * @property string|null $debt_collection_before
 * @property string|null $debt_collection_after
 * @property string|null $refund_before
 * @property string|null $refund_after
 * @property string|null $paid_before
 * @property string|null $paid_after
 * @property string|null $credit_before
 * @property string|null $credit_after
 * @property string|null $sale_total
 * @property string|null $retained_delta
 * @property string|null $current_sale_delta
 * @property string|null $debt_collection_delta
 * @property string|null $refund_delta
 * @property string|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property string|null $rejected_by
 * @property CarbonImmutable|null $rejected_at
 * @property string|null $rejection_reason
 * @property string|null $approve_request_result_id
 * @property string|null $reject_request_result_id
 * @property string|null $preview_fingerprint
 * @property CarbonImmutable|null $posted_at
 * @property bool $cash_projection_applied
 * @property string|null $cash_effect_session_id
 * @property string|null $cash_delta
 * @property int|null $cash_version_before
 * @property int|null $cash_version_after
 * @property string|null $projection_before
 * @property string|null $projection_after
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property array<string,mixed>|null $posting_manifest
 * @property string $previous_status
 */
class SettlementCorrection extends FinancialRecord
{
    protected $table = 'settlement_corrections';

    protected function casts(): array
    {
        return ['source_version' => 'integer', 'result_source_version' => 'integer', 'version' => 'integer', 'normalized_requested_changes' => 'array', 'before_manifest' => 'array', 'after_manifest' => 'array', 'requested_at' => 'immutable_datetime', 'evidence_refs' => 'array', 'amount_tendered_before' => 'decimal:0', 'amount_tendered_after' => 'decimal:0', 'change_before' => 'decimal:0', 'change_after' => 'decimal:0', 'retained_before' => 'decimal:0', 'retained_after' => 'decimal:0', 'current_sale_before' => 'decimal:0', 'current_sale_after' => 'decimal:0', 'debt_collection_before' => 'decimal:0', 'debt_collection_after' => 'decimal:0', 'refund_before' => 'decimal:0', 'refund_after' => 'decimal:0', 'paid_before' => 'decimal:0', 'paid_after' => 'decimal:0', 'credit_before' => 'decimal:0', 'credit_after' => 'decimal:0', 'sale_total' => 'decimal:0', 'retained_delta' => 'decimal:0', 'current_sale_delta' => 'decimal:0', 'debt_collection_delta' => 'decimal:0', 'refund_delta' => 'decimal:0', 'approved_at' => 'immutable_datetime', 'rejected_at' => 'immutable_datetime', 'posted_at' => 'immutable_datetime', 'cash_projection_applied' => 'boolean', 'cash_delta' => 'decimal:0', 'cash_version_before' => 'integer', 'cash_version_after' => 'integer', 'projection_before' => 'decimal:0', 'projection_after' => 'decimal:0', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime', 'posting_manifest' => 'array'];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        $originalStatus = $this->getRawOriginal('status');
        $originalVersion = $this->getRawOriginal('version');
        if ($originalStatus === 'PENDING_APPROVAL' && $this->status === 'POSTING' && $this->version === $originalVersion) {
            $this->onlyFinancialChanges(['status', 'result_source_version', 'posting_shift_id', 'posting_period_id', 'posting_cash_session_id', 'after_manifest', 'amount_tendered_before', 'amount_tendered_after', 'change_before', 'change_after', 'retained_before', 'retained_after', 'current_sale_before', 'current_sale_after', 'debt_collection_before', 'debt_collection_after', 'refund_before', 'refund_after', 'paid_before', 'paid_after', 'credit_before', 'credit_after', 'sale_total', 'retained_delta', 'current_sale_delta', 'debt_collection_delta', 'refund_delta', 'approved_by', 'approved_at', 'approve_request_result_id', 'preview_fingerprint', 'cash_projection_applied', 'cash_effect_session_id', 'cash_delta', 'cash_version_before', 'cash_version_after', 'projection_before', 'projection_after', 'posting_manifest']);

            return;
        }
        if ($originalStatus === 'POSTING' && $this->status === 'POSTED' && $originalVersion < 4294967295 && $this->version === $originalVersion + 1) {
            $this->onlyFinancialChanges(['status', 'version', 'posted_at']);

            return;
        }
        if ($originalStatus === 'PENDING_APPROVAL' && $this->status === 'REJECTED' && $originalVersion < 4294967295 && $this->version === $originalVersion + 1) {
            $this->onlyFinancialChanges(['status', 'version', 'rejected_by', 'rejected_at', 'rejection_reason', 'reject_request_result_id']);

            return;
        }
        throw new DomainError('CORRECTION_STATE_INVALID', 'Yêu cầu chỉ được duyệt hoặc từ chối một lần, giữ nguyên dữ liệu đã yêu cầu.');
    }

    /** @return BelongsTo<SettlementCorrectionRoot, $this> */
    public function root(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrectionRoot::class, 'root_id');
    }

    /** @return BelongsTo<PaymentReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PaymentReceipt::class, 'receipt_id');
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    /** @return BelongsTo<SettlementCorrection, $this> */
    public function previousCorrection(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrection::class, 'previous_correction_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function rejector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /** @return BelongsTo<CashSession, $this> */
    public function originalSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'original_cash_session_id');
    }

    /** @return BelongsTo<CashSession, $this> */
    public function postingSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'posting_cash_session_id');
    }

    /** @return HasMany<SettlementCorrectionAccountEffect, $this> */
    public function effects(): HasMany
    {
        return $this->hasMany(SettlementCorrectionAccountEffect::class, 'correction_id');
    }

    /** @return HasMany<SettlementCorrectionSegment, $this> */
    public function segments(): HasMany
    {
        return $this->hasMany(SettlementCorrectionSegment::class, 'correction_id');
    }

    /** @return HasOne<SettlementCorrectionPosting, $this> */
    public function posting(): HasOne
    {
        return $this->hasOne(SettlementCorrectionPosting::class, 'correction_id');
    }

    /** @return HasOne<CorrectionRefundSource, $this> */
    public function refundSource(): HasOne
    {
        return $this->hasOne(CorrectionRefundSource::class, 'correction_id');
    }
}
