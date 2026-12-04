<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Actions;

use App\Models\CashSession;
use App\Models\RefundObligation;
use App\Models\RequestResult;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationData;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationFacts;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Services\RefundContext;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Modules\Payments\Refunds\Sources\ReturnFinancialSourceProof;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Modules\Receivables\Actions\PostEntry;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Decimal\Money;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Internal writer, called only inside the owning CommandRunner transaction. */
final class ReturnResolutionPosting
{
    public function __construct(private Clock $clock, private PostEntry $entries, private ReturnFinancialState $state,
        private ReturnFinancialSourceProof $proof) {}

    public function register(User $actor, ReturnRegistrationFacts $facts, string $reason, CommandContext $command,
        ?ReturnRegistrationData $registration = null): ReturnFinancialResolution
    {
        Guard::check(DB::transactionLevel() > 0 && $command->actorUserId === $actor->id && $command->siteId === $facts->body['site_id'], 'REFUND_POSTING_CONTEXT');
        $source = $facts->body;
        $claim = $this->claim($command);
        $basis = $source['payment_basis'];
        $record = ReturnFinancialResolution::query()->create([
            'code' => 'RFR-'.str_replace('-', '', (string) Str::uuid7()), 'sale_id' => $source['sale_id'],
            'site_id' => $source['site_id'], 'source_kind' => $source['source_kind'], 'source_id' => $source['source_id'],
            'sale_return_id' => $source['source_kind'] === 'RETURN' ? $source['source_id'] : null,
            'sale_correction_id' => $source['source_kind'] === 'VOID' ? $source['source_id'] : null,
            'correction_type' => $source['source_kind'] === 'VOID' ? 'VOID' : null,
            'source_shift_id' => $source['source_shift_id'], 'source_period_id' => $source['source_period_id'],
            'created_by' => $actor->id, 'create_request_result_id' => $claim->id,
            'basis_kind' => $basis['basis_kind'] === 'KNOWN_PAYMENT' ? 'CHECKOUT' : 'LEGACY',
            'sale_settlement_snapshot_id' => $basis['sale_settlement_snapshot_id'], 'payment_receipt_id' => $basis['payment_receipt_id'],
            'customer_id' => $source['customer_id'], 'account_id' => $basis['account_id'],
            'source_version' => $source['source_version'], 'source_fingerprint' => $source['source_fingerprint'],
            'return_value' => $source['return_value'], 'source_manifest' => [...$source,
                'registration_command' => ['mode' => $registration === null ? 'AUTO' : 'MANUAL', 'operation' => $command->operation,
                    'normalized_payload' => $registration?->payload(), 'payload_hash' => $claim->payload_hash]], 'reason' => $reason,
            'status' => 'PENDING_REVIEW', 'version' => 1,
        ]);
        $this->state->assertPosting($record->id, $command);

        return $record;
    }

    public function settleDebtFirst(User $actor, ReturnRegistrationFacts $facts, Shift $shift, CashSession $cash,
        string $reason, CommandContext $command, ?string $recipientReference = null): ReturnFinancialResolution
    {
        Guard::check(DB::transactionLevel() > 0 && $command->actorUserId === $actor->id
            && $command->siteId === $facts->body['site_id'] && $facts->body['source_kind'] === 'RETURN', 'REFUND_POSTING_CONTEXT');
        $source = $facts->body;
        $claim = $this->claim($command);
        $before = $this->proof->debtFirstBeforeSnapshot($facts, $command, 'mysql');
        $basis = $before['payment_basis'];
        $account = $before['account'];
        if ($source['customer_id'] !== null && ($account === null || ($account['initialization_status'] ?? null) !== 'READY')) {
            throw new DomainError('ACCOUNT_NOT_INITIALIZED', 'Tài khoản công nợ của khách tại sạp chưa được xác nhận nợ đầu; không thể tự coi nợ bằng 0.', 409);
        }
        $r = Money::of($source['return_value']);
        $d = Money::of($account !== null ? (string) $account['balance'] : '0');
        $c = $r->compareTo($d) <= 0 ? $r : $d;
        $f = $r->minus($c);
        $dAfter = $d->minus($c);
        $hasDebt = $c->isPositive();
        $hasRefund = $f->isPositive();
        if ($hasDebt && $account !== null && ($account['version'] >= 4294967295 || BigInteger::of($account['last_sequence'])->isGreaterThanOrEqualTo('18446744073709551615'))) {
            throw new DomainError('RECEIVABLE_SEQUENCE_LIMIT', 'Tài khoản vượt giới hạn phiên bản hoặc thứ tự ghi sổ.', 422);
        }
        $statusAfter = $hasRefund ? 'APPROVED_PENDING_PAYOUT' : 'SETTLED';
        $accountVersionAfter = $account === null ? null : ($hasDebt ? $account['version'] + 1 : $account['version']);
        $accountSequenceAfter = $account === null ? null : ($hasDebt ? BigInteger::of($account['last_sequence'])->plus(1)->__toString() : (string) $account['last_sequence']);
        $beneficiary = $hasRefund ? ($source['customer_id'] === null ? 'REFERENCE' : 'CUSTOMER') : null;
        $saleCode = (string) Sale::query()->whereKey($source['sale_id'])->value('code');
        $recipient = $beneficiary === 'REFERENCE'
            ? ($recipientReference !== null && trim($recipientReference) !== '' ? trim($recipientReference) : 'Khách lẻ - '.$saleCode)
            : null;
        $beneficiaryKey = $beneficiary === 'CUSTOMER' ? $source['customer_id'] : $recipient;
        $now = $this->clock->now();
        $plan = [
            'return_value' => $r->toString(),
            'debt_before' => $d->toString(),
            'debt_cancel_amount' => $c->toString(),
            'refund_amount' => $f->toString(),
            'debt_after' => $dAfter->toString(),
            'create_debt_entry' => $hasDebt,
            'create_obligation' => $hasRefund,
            'status' => $statusAfter,
            'account_delta' => $hasDebt ? $c->negated()->toString() : null,
            'account_version_after' => $accountVersionAfter,
            'account_sequence_after' => $accountSequenceAfter,
        ];
        $known = $basis['mode'] === 'KNOWN_PAYMENT';
        $record = ReturnFinancialResolution::query()->create([
            'code' => 'RFR-'.str_replace('-', '', (string) Str::uuid7()),
            'sale_id' => $source['sale_id'],
            'site_id' => $source['site_id'],
            'source_kind' => 'RETURN',
            'source_id' => $source['source_id'],
            'sale_return_id' => $source['source_id'],
            'sale_correction_id' => null,
            'correction_type' => null,
            'source_shift_id' => $source['source_shift_id'],
            'source_period_id' => $source['source_period_id'],
            'created_by' => $actor->id,
            'create_request_result_id' => $claim->id,
            'basis_kind' => $known ? 'CHECKOUT' : 'LEGACY',
            'settlement_policy' => 'DEBT_FIRST',
            'sale_settlement_snapshot_id' => $basis['sale_settlement_snapshot_id'],
            'payment_receipt_id' => $basis['payment_receipt_id'],
            'customer_id' => $source['customer_id'],
            'account_id' => $account['id'] ?? null,
            'source_version' => $source['source_version'],
            'source_fingerprint' => $source['source_fingerprint'],
            'return_value' => $source['return_value'],
            'source_manifest' => [...$source,
                'registration_command' => ['mode' => 'AUTO', 'operation' => $command->operation,
                    'normalized_payload' => null, 'payload_hash' => $claim->payload_hash]],
            'reason' => $reason,
            'status' => 'POSTING',
            'version' => 1,
            'posting_shift_id' => $shift->id,
            'posting_period_id' => $shift->business_period_id,
            'posting_cash_session_id' => $cash->id,
            'approved_by' => $actor->id,
            'approve_request_result_id' => $claim->id,
            'approved_at' => $now,
            'beneficiary_kind' => $beneficiary,
            'beneficiary_key' => $beneficiaryKey,
            'recipient_reference' => $recipient,
            'refund_amount' => $f->toString(),
            'debt_cancel_amount' => $c->toString(),
            'effective_sale_total' => $before['sale']['value'],
            'effective_paid_amount' => $known ? $basis['effective_paid_amount'] : null,
            'effective_credit_amount' => $known ? $basis['effective_credit_amount'] : null,
            'effective_source_version' => $basis['effective_source_version'],
            'prior_refund_amount' => $before['sale']['prior_refund_amount'],
            'prior_debt_cancel_amount' => $before['sale']['prior_debt_cancel_amount'],
            'account_balance_before' => $account !== null ? $d->toString() : null,
            'account_balance_after' => $account !== null ? $dAfter->toString() : null,
            'account_version_before' => $account['version'] ?? null,
            'account_version_after' => $accountVersionAfter,
            'account_sequence_before' => $account !== null ? (string) $account['last_sequence'] : null,
            'account_sequence_after' => $accountSequenceAfter,
            'debt_signed_amount' => $hasDebt ? $c->negated()->toString() : null,
            'approval_manifest' => [
                'schema' => 2,
                'policy' => 'DEBT_FIRST',
                'source' => $before,
                'plan' => $plan,
                'context' => [
                    'schema' => 2,
                    'site_id' => $shift->site_id,
                    'shift' => ['id' => $shift->id, 'period_id' => $shift->business_period_id, 'mode' => $shift->operating_mode, 'status' => $shift->status],
                    'cash' => ['id' => $cash->id, 'state' => $cash->state],
                ],
            ],
        ]);
        $entry = $hasDebt ? $this->entries->postReturnDebtCancel($actor, $record->id) : null;
        $obligation = $hasRefund ? RefundObligation::query()->create([
            'source_type' => 'RETURN', 'source_id' => $record->id, 'return_financial_resolution_id' => $record->id,
            'site_id' => $record->site_id, 'sale_id' => $record->sale_id, 'customer_id' => $record->customer_id,
            'beneficiary_kind' => $beneficiary, 'beneficiary_key' => $beneficiaryKey, 'recipient_reference' => $recipient,
            'approved_amount' => $f->toString(), 'paid_amount' => '0', 'remaining_amount' => $f->toString(),
            'reserved_amount' => '0', 'version' => 1, 'status' => 'APPROVED_PENDING_PAYOUT',
            'approved_by' => $actor->id, 'approved_at' => $now, 'request_result_id' => $claim->id,
        ]) : null;
        $record->fill([
            'status' => $statusAfter,
            'version' => 2,
            'posted_at' => $now,
            'debt_entry_id' => $entry?->id,
            'refund_obligation_id' => $obligation?->id,
        ])->save();
        $this->state->assertPosting($record->id, $command);

        return $record;
    }

    /** @param array<string,mixed> $facts
     * @param  array<string,mixed>  $plan
     */
    public function approve(User $actor, ReturnApprovalData $approval, RefundContext $context,
        array $facts, array $plan, string $fingerprint, CommandContext $command): ReturnFinancialResolution
    {
        Guard::check(DB::transactionLevel() > 0 && $context->source instanceof ReturnResolutionSnapshot, 'REFUND_POSTING_CONTEXT');
        $input = $approval->payload();
        $source = ReturnFinancialResolution::query()->whereKey($input['resolution_id'])->lockForUpdate()->firstOrFail();
        Guard::check($source->status === 'PENDING_REVIEW' && $source->version === $input['expected_version'], 'REFUND_POSTING_PHASE');
        $claim = $this->claim($command);
        $account = $facts['account'];
        $payment = $facts['payment'];
        $hasDebt = $plan['create_debt_entry'];
        $hasRefund = $plan['create_obligation'];
        $legacy = $hasDebt && $payment['mode'] === 'LEGACY_OPENING';
        $now = $this->clock->now();
        $beneficiary = $hasRefund ? ($source->customer_id === null ? 'REFERENCE' : 'CUSTOMER') : null;
        $recipient = $beneficiary === 'REFERENCE' ? $input['recipient_reference'] : null;
        Guard::check($beneficiary !== 'REFERENCE' || (is_string($recipient) && trim($recipient) !== ''), 'REFUND_RECIPIENT_REQUIRED');
        $source->fill([
            'status' => 'POSTING', 'account_id' => $account['id'] ?? $source->account_id,
            'posting_shift_id' => $context->shift->id, 'posting_period_id' => $context->shift->business_period_id,
            'posting_cash_session_id' => $context->cash->id, 'approved_by' => $actor->id, 'approve_request_result_id' => $claim->id,
            'approved_at' => $now, 'beneficiary_kind' => $beneficiary,
            'beneficiary_key' => $beneficiary === 'CUSTOMER' ? $source->customer_id : $recipient, 'recipient_reference' => $recipient,
            'confirmed_remaining_paid_amount' => $input['confirmed_remaining_paid_amount'],
            'confirmed_remaining_unpaid_amount' => $input['confirmed_remaining_unpaid_amount'],
            'confirmed_paid_amount' => $input['confirmed_paid_amount'], 'confirmed_unpaid_amount' => $input['confirmed_unpaid_amount'],
            'refund_amount' => $plan['refund_amount'], 'debt_cancel_amount' => $plan['debt_cancel_amount'],
            'effective_sale_total' => $facts['sale']['value'],
            'effective_paid_amount' => $payment['mode'] === 'KNOWN_PAYMENT' ? $payment['effective_paid'] : null,
            'effective_credit_amount' => $payment['mode'] === 'KNOWN_PAYMENT' ? $payment['effective_credit'] : null,
            'effective_source_version' => $input['expected_effective_source_version'],
            'prior_refund_amount' => $facts['sale']['prior_refund_amount'], 'prior_debt_cancel_amount' => $facts['sale']['prior_debt_cancel_amount'],
            'account_balance_before' => $hasDebt ? $account['balance'] : null,
            'account_balance_after' => $hasDebt ? $plan['account_balance_after'] : null,
            'account_version_before' => $hasDebt ? $account['version'] : null,
            'account_version_after' => $hasDebt ? $plan['account_version_after'] : null,
            'account_sequence_before' => $hasDebt ? $account['sequence'] : null,
            'account_sequence_after' => $hasDebt ? $plan['account_sequence_after'] : null,
            'debt_signed_amount' => $hasDebt ? $plan['account_delta'] : null,
            'opening_receivable_id' => $legacy ? $payment['opening']['id'] : null,
            'legacy_opening_amount' => $legacy ? $payment['opening']['amount'] : null,
            'legacy_sale_unpaid_cap' => $legacy ? $payment['evidenced_original_unpaid'] : null,
            'legacy_prior_sale_debt_cancel' => $legacy ? $facts['sale']['prior_debt_cancel_amount'] : null,
            'legacy_prior_opening_debt_cancel' => $legacy ? $payment['prior_opening_cancellations'] : null,
            'legacy_evidence_note' => $legacy ? $input['legacy_evidence_note'] : null,
            'approval_manifest' => ['schema' => 1, 'source' => $context->source->body, 'facts' => $facts, 'evidence' => $context->evidence,
                'context' => $context->manifest(), 'plan' => $plan, 'preview_fingerprint' => $fingerprint],
            'normalized_approval' => $input, 'evidence_refs' => $input['evidence_receipt_ids'], 'evidence_note' => $input['evidence_note'],
        ])->save();
        $entry = $hasDebt ? $this->entries->postReturnDebtCancel($actor, $source->id) : null;
        $obligation = $hasRefund ? RefundObligation::query()->create([
            'source_type' => 'RETURN', 'source_id' => $source->id, 'return_financial_resolution_id' => $source->id,
            'site_id' => $source->site_id, 'sale_id' => $source->sale_id, 'customer_id' => $source->customer_id,
            'beneficiary_kind' => $beneficiary, 'beneficiary_key' => $source->beneficiary_key, 'recipient_reference' => $recipient,
            'approved_amount' => $plan['refund_amount'], 'paid_amount' => '0', 'remaining_amount' => $plan['refund_amount'],
            'reserved_amount' => '0', 'version' => 1, 'status' => 'APPROVED_PENDING_PAYOUT',
            'approved_by' => $actor->id, 'approved_at' => $now, 'request_result_id' => $claim->id,
        ]) : null;
        $source->fill(['status' => $plan['status'], 'version' => $plan['source_version_after'], 'posted_at' => $now,
            'debt_entry_id' => $entry?->id, 'refund_obligation_id' => $obligation?->id])->save();
        $this->state->assertPosting($source->id, $command);

        return $source;
    }

    private function claim(CommandContext $command): RequestResult
    {
        $claim = RequestResult::query()->where('operation', $command->operation)->where('request_key', $command->requestKey)
            ->where('actor_user_id', $command->actorUserId)->where('site_id', $command->siteId)->sole();
        Guard::check($claim->posted_at === null && $claim->result_payload === null && $claim->result_reference === null, 'REFUND_POSTING_CLAIM');

        return $claim;
    }
}
