<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $sale_id
 * @property string $site_id
 * @property string $source_id
 * @property string|null $sale_return_id
 * @property string|null $sale_correction_id
 * @property string $source_shift_id
 * @property string $source_period_id
 * @property string $created_by
 * @property string $create_request_result_id
 * @property string|null $sale_settlement_snapshot_id
 * @property string|null $payment_receipt_id
 * @property string|null $customer_id
 * @property string|null $account_id
 * @property string|null $opening_receivable_id
 * @property string|null $posting_shift_id
 * @property string|null $posting_period_id
 * @property string|null $posting_cash_session_id
 * @property string|null $approved_by
 * @property string|null $approve_request_result_id
 * @property string|null $debt_entry_id
 * @property string|null $refund_obligation_id
 * @property string $code
 * @property string $source_kind
 * @property string|null $correction_type
 * @property string $basis_kind
 * @property string $settlement_policy
 * @property string $status
 * @property string $source_fingerprint
 * @property string|null $beneficiary_kind
 * @property string|null $beneficiary_key
 * @property string|null $recipient_reference
 * @property int $source_version
 * @property int $version
 * @property int|null $account_version_before
 * @property int|null $account_version_after
 * @property int|null $effective_source_version
 * @property string|null $account_sequence_before
 * @property string|null $account_sequence_after
 * @property string $return_value
 * @property string|null $confirmed_remaining_paid_amount
 * @property string|null $confirmed_remaining_unpaid_amount
 * @property string|null $confirmed_paid_amount
 * @property string|null $confirmed_unpaid_amount
 * @property string|null $refund_amount
 * @property string|null $debt_cancel_amount
 * @property string|null $debt_signed_amount
 * @property string|null $effective_sale_total
 * @property string|null $effective_paid_amount
 * @property string|null $effective_credit_amount
 * @property string|null $prior_refund_amount
 * @property string|null $prior_debt_cancel_amount
 * @property string|null $account_balance_before
 * @property string|null $account_balance_after
 * @property string|null $legacy_opening_amount
 * @property string|null $legacy_sale_unpaid_cap
 * @property string|null $legacy_prior_sale_debt_cancel
 * @property string|null $legacy_prior_opening_debt_cancel
 * @property array<string,mixed> $source_manifest
 * @property array<string,mixed>|null $approval_manifest
 * @property array<string,mixed>|null $normalized_approval
 * @property list<mixed>|null $evidence_refs
 * @property string $reason
 * @property string|null $evidence_note
 * @property string|null $legacy_evidence_note
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $posted_at
 */
class ReturnFinancialResolution extends FinancialRecord
{
    protected $table = 'return_financial_resolutions';

    protected function casts(): array
    {
        return ['source_version' => 'integer', 'version' => 'integer', 'account_version_before' => 'integer', 'account_version_after' => 'integer', 'effective_source_version' => 'integer', 'account_sequence_before' => 'string', 'account_sequence_after' => 'string', 'return_value' => 'decimal:0', 'confirmed_remaining_paid_amount' => 'decimal:0', 'confirmed_remaining_unpaid_amount' => 'decimal:0', 'confirmed_paid_amount' => 'decimal:0', 'confirmed_unpaid_amount' => 'decimal:0', 'refund_amount' => 'decimal:0', 'debt_cancel_amount' => 'decimal:0', 'debt_signed_amount' => 'decimal:0', 'effective_sale_total' => 'decimal:0', 'effective_paid_amount' => 'decimal:0', 'effective_credit_amount' => 'decimal:0', 'prior_refund_amount' => 'decimal:0', 'prior_debt_cancel_amount' => 'decimal:0', 'account_balance_before' => 'decimal:0', 'account_balance_after' => 'decimal:0', 'legacy_opening_amount' => 'decimal:0', 'legacy_sale_unpaid_cap' => 'decimal:0', 'legacy_prior_sale_debt_cancel' => 'decimal:0', 'legacy_prior_opening_debt_cancel' => 'decimal:0', 'source_manifest' => 'array', 'approval_manifest' => 'array', 'normalized_approval' => 'array', 'evidence_refs' => 'array', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime', 'posted_at' => 'immutable_datetime'];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        $old = $this->getRawOriginal('status');
        $version = (int) $this->getRawOriginal('version');
        if ($old === 'PENDING_REVIEW' && $this->status === 'POSTING' && $this->version === $version) {
            $this->onlyFinancialChanges(['account_id', 'opening_receivable_id', 'posting_shift_id', 'posting_period_id', 'posting_cash_session_id', 'approved_by', 'approve_request_result_id', 'status', 'beneficiary_kind', 'beneficiary_key', 'recipient_reference', 'account_version_before', 'account_version_after', 'effective_source_version', 'account_sequence_before', 'account_sequence_after', 'confirmed_remaining_paid_amount', 'confirmed_remaining_unpaid_amount', 'confirmed_paid_amount', 'confirmed_unpaid_amount', 'refund_amount', 'debt_cancel_amount', 'debt_signed_amount', 'effective_sale_total', 'effective_paid_amount', 'effective_credit_amount', 'prior_refund_amount', 'prior_debt_cancel_amount', 'account_balance_before', 'account_balance_after', 'legacy_opening_amount', 'legacy_sale_unpaid_cap', 'legacy_prior_sale_debt_cancel', 'legacy_prior_opening_debt_cancel', 'approval_manifest', 'normalized_approval', 'evidence_refs', 'evidence_note', 'legacy_evidence_note', 'approved_at']);

            return;
        }
        if ($old === 'POSTING' && in_array($this->status, ['APPROVED_PENDING_PAYOUT', 'SETTLED'], true) && $this->version === $version + 1) {
            $this->onlyFinancialChanges(['status', 'version', 'debt_entry_id', 'refund_obligation_id', 'posted_at']);

            return;
        }
        throw new DomainError('RETURN_RESOLUTION_IMMUTABLE', 'Giữ nguyên nguồn và quyết định tài chính đã ghi.');
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    /** @return BelongsTo<SaleReturn, $this> */
    public function sourceReturn(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class, 'sale_return_id');
    }

    /** @return BelongsTo<SaleCorrection, $this> */
    public function sourceVoid(): BelongsTo
    {
        return $this->belongsTo(SaleCorrection::class, 'sale_correction_id');
    }

    /** @return BelongsTo<SaleSettlementSnapshot, $this> */
    public function settlementSnapshot(): BelongsTo
    {
        return $this->belongsTo(SaleSettlementSnapshot::class, 'sale_settlement_snapshot_id');
    }

    /** @return BelongsTo<PaymentReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PaymentReceipt::class, 'payment_receipt_id');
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

    /** @return BelongsTo<OpeningReceivable, $this> */
    public function openingReceivable(): BelongsTo
    {
        return $this->belongsTo(OpeningReceivable::class, 'opening_receivable_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<CashSession, $this> */
    public function postingSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'posting_cash_session_id');
    }

    /** @return BelongsTo<ReceivableEntry, $this> */
    public function debtEntry(): BelongsTo
    {
        return $this->belongsTo(ReceivableEntry::class, 'debt_entry_id');
    }

    /** @return BelongsTo<RefundObligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(RefundObligation::class, 'refund_obligation_id');
    }
}
