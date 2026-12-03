<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Actions;

use App\Models\RefundObligation;
use App\Models\RequestResult;
use App\Models\ReturnFinancialResolution;
use App\Models\User;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationData;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationFacts;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Services\RefundContext;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Modules\Receivables\Actions\PostEntry;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Internal writer, called only inside the owning CommandRunner transaction. */
final class ReturnResolutionPosting
{
    public function __construct(private Clock $clock, private PostEntry $entries, private ReturnFinancialState $state) {}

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
