<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Sources;

use App\Modules\Payments\Corrections\Data\CorrectionCommandResult;
use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Modules\Payments\Corrections\Data\CurrentCorrectionClaim;
use App\Modules\Payments\Corrections\Data\EffectiveReceiptSnapshot;
use App\Modules\Payments\Corrections\Data\ReceiptGraph;
use App\Modules\Payments\Corrections\Services\PrepareCorrectionPlan;
use App\Modules\Payments\Corrections\Support\CorrectionGuard as Guard;
use App\Support\Commands\CanonicalPayload;
use Brick\Math\BigInteger;

final class CorrectionSourceProof
{
    public const string CREATE = 'payments.settlement-corrections.create';

    public const string APPROVE = 'payments.settlement-corrections.approve';

    public const string REJECT = 'payments.settlement-corrections.reject';

    public function __construct(private PrepareCorrectionPlan $plans) {}

    /**
     * @param  array<string,mixed>  $source
     * @param  array<array-key,array<string,mixed>>  $requests
     */
    public function claim(array $source, array $requests, string $field, string $operation, string $actor, ?CurrentCorrectionClaim $current = null): void
    {
        $request = $requests[$source[$field] ?? ''] ?? null;
        if ($request !== null && $current?->permits($request, $source, $field, $operation, $actor)) {
            return;
        }
        Guard::check($request !== null && ($request['site_id'] ?? null) === $source['site_id'] && ($request['actor_user_id'] ?? null) === $actor
            && ($request['operation'] ?? null) === $operation && ($request['posted_at'] ?? null) !== null
            && ($request['result_reference'] ?? null) === $source['id'] && is_array($request['result_payload'] ?? null)
            && ($request['result_payload']['document_id'] ?? null) === $source['id']
            && is_string($request['payload_hash'] ?? null) && preg_match('/\A[a-f0-9]{64}\z/D', $request['payload_hash']) === 1,
            'CORRECTION_COMMAND_PROOF');
        Guard::check(Guard::same($request['result_payload'], CorrectionCommandResult::fromSourceFacts($source, $operation)), 'CORRECTION_COMMAND_PROOF');
    }

    /** Historical POSTED proof; no current active/OPEN requirement is imposed on old source sessions. */
    /**
     * @param  array<string,mixed>  $source
     * @return array<string,mixed>
     */
    public function posted(array $source, EffectiveReceiptSnapshot $before, ReceiptGraph $graph, ?CurrentCorrectionClaim $current = null): array
    {
        $plan = $this->plan($source, $before, $graph, $current);
        $this->effects($source, $graph, $plan['effects']);
        $this->refund($source, $graph, $plan['new_refund']);

        return $plan;
    }

    /** One server-derived nonzero leg. Other legs may still be staged in the outer transaction. */
    /**
     * @param  array<string,mixed>  $source
     * @return array<string,mixed>
     */
    public function postingEffect(array $source, EffectiveReceiptSnapshot $before, ReceiptGraph $graph, CurrentCorrectionClaim $current, string $effectId): array
    {
        Guard::check($source['status'] === 'POSTING' && ($source['posted_at'] ?? null) === null
            && $current->row['operation'] === self::APPROVE && $current->row['id'] === $source['approve_request_result_id'], 'CORRECTION_STAGED_SOURCE');
        $plan = $this->plan($source, $before, $graph, $current);
        $effects = Guard::indexed($graph->effects);
        $effect = $effects[$effectId] ?? null;
        Guard::check($effect !== null && $effect['correction_id'] === $source['id'] && ($effect['entry_id'] ?? null) === null, 'CORRECTION_STAGED_EFFECT');
        $expected = array_values(array_filter($plan['effects'], fn (array $e): bool => $e['account_id'] === $effect['account_id']));
        Guard::check(count($expected) === 1, 'CORRECTION_EFFECT_PLAN');
        $line = (int) array_search($expected[0], $plan['effects'], true) + 1;
        foreach ($expected[0] as $field => $value) {
            Guard::check(($effect[$field] ?? null) === $value, 'CORRECTION_EFFECT_PLAN');
        }
        Guard::check($effect['line_no'] === $line && $effect['root_id'] === $source['root_id'] && $effect['receipt_id'] === $source['receipt_id']
            && $effect['site_id'] === $source['site_id'] && $effect['posting_shift_id'] === $source['posting_shift_id']
            && $effect['posting_period_id'] === $source['posting_period_id'], 'CORRECTION_EFFECT_SCOPE');
        Guard::check(array_filter($graph->entries, fn (array $e): bool => ($e['settlement_correction_effect_id'] ?? null) === $effectId
            || (($e['source_id'] ?? null) === $source['id'] && ($e['source_leg'] ?? null) === 'ACCOUNT_EFFECT:'.$line)) === [], 'CORRECTION_EFFECT_ALREADY_POSTED');
        $accounts = Guard::indexed($graph->accounts);
        $account = $accounts[$effect['account_id']] ?? [];
        Guard::check(($account['customer_id'] ?? null) === $effect['customer_id'] && ($account['site_id'] ?? null) === $source['site_id']
            && ($account['initialization_status'] ?? null) === 'READY' && ($account['balance'] ?? null) === $effect['balance_before']
            && ($account['version'] ?? null) === $effect['version_before'] && ($account['last_sequence'] ?? null) === $effect['sequence_before'], 'CORRECTION_ACCOUNT_CHANGED');

        return $effect;
    }

    /**
     * @param  array<string,mixed>  $source
     * @return array<string,mixed>
     */
    private function plan(array $source, EffectiveReceiptSnapshot $before, ReceiptGraph $graph, ?CurrentCorrectionClaim $current): array
    {
        $requests = Guard::indexed($graph->requests);
        $this->claim($source, $requests, 'create_request_result_id', self::CREATE, $source['requested_by'], $current);
        $this->claim($source, $requests, 'approve_request_result_id', self::APPROVE, $source['approved_by'], $current);
        $context = $source['posting_manifest'] ?? null;
        Guard::check(is_array($context) && ($context['schema'] ?? null) === 1 && ($context['actor_id'] ?? null) === $source['approved_by']
            && ($context['site_id'] ?? null) === $source['site_id'] && ($context['source_fingerprint'] ?? null) === $before->fingerprint
            && Guard::uuid($context['activation_epoch_id'] ?? null), 'CORRECTION_POSTING_MANIFEST');
        $shift = $context['shift'] ?? [];
        $cash = $context['cash'] ?? [];
        Guard::check(($shift['id'] ?? null) === $source['posting_shift_id'] && ($shift['period_id'] ?? null) === $source['posting_period_id']
            && ($shift['status'] ?? null) === 'OPEN' && ($shift['mode'] ?? null) === 'STOCK_AND_CASH'
            && ($cash['id'] ?? null) === $source['posting_cash_session_id'] && ($cash['site_id'] ?? null) === $source['site_id']
            && ($cash['shift_id'] ?? null) === $source['posting_shift_id'] && ($cash['period_id'] ?? null) === $source['posting_period_id']
            && ($cash['state'] ?? null) === 'OPEN', 'CORRECTION_POSTING_SCOPE');
        Guard::version($shift['version'] ?? null);
        Guard::version($cash['version'] ?? null);
        Guard::money($cash['posted_balance'] ?? null);
        Guard::check(Guard::money($cash['sequence'] ?? null)->isLessThanOrEqualTo('18446744073709551615'), 'CORRECTION_CASH_SEQUENCE');
        $request = CorrectionRequestData::from($source['normalized_requested_changes']);
        Guard::check($request->values['kind'] === $source['kind'] && $request->values['expected_shift_id'] === $source['expected_shift_id']
            && ($context['request_hash'] ?? null) === (new CanonicalPayload)->hash($request->payload()), 'CORRECTION_REQUEST_FACTS');
        $plan = $this->plans->prepare($before, $request, $context);
        foreach (['amount_tendered' => 'amount_tendered', 'change' => 'change', 'retained' => 'retained', 'current_sale' => 'current_sale',
            'debt_collection' => 'debt_collection', 'refund' => 'refund', 'paid' => 'paid', 'credit' => 'credit'] as $stateKey => $column) {
            Guard::check(($source[$column.'_before'] ?? null) === $before->body['money'][$stateKey]
                && ($source[$column.'_after'] ?? null) === $plan['money'][$stateKey], 'CORRECTION_AMOUNT_PROOF');
        }
        Guard::check(($source['sale_total'] ?? null) === ($before->body['receipt_kind'] === 'CHECKOUT' ? $before->body['money']['sale_total'] : null), 'CORRECTION_SALE_TOTAL');
        foreach (['retained', 'current_sale', 'debt_collection', 'refund'] as $field) {
            $delta = (string) BigInteger::of($plan['money'][$field])->minus($before->body['money'][$field]);
            Guard::check(($source[$field.'_delta'] ?? null) === $delta, 'CORRECTION_DELTA_PROOF');
        }
        $this->cash($source, $context, $plan['retained_delta']);

        return $plan;
    }

    /**
     * @param  array<string,mixed>  $source
     * @param  array<string,mixed>  $context
     */
    private function cash(array $source, array $context, string $delta): void
    {
        $same = $source['original_cash_session_id'] === $source['posting_cash_session_id'];
        Guard::check(($context['original_cash_state'] ?? null) === ($same ? 'OPEN' : 'CLOSED'), 'CORRECTION_ORIGIN_CASH_STATE');
        $applied = $same && $delta !== '0';
        Guard::check(($source['cash_projection_applied'] ?? null) === $applied && ($source['cash_delta'] ?? null) === $delta, 'CORRECTION_CASH_APPLICABILITY');
        if ($applied) {
            $cash = $context['cash'];
            $after = Guard::money($cash['posted_balance'])->plus(Guard::money($delta, true));
            Guard::check(! $after->isNegative() && $after->isLessThanOrEqualTo('99999999999999999999') && $cash['version'] < 4294967295
                && ($source['cash_effect_session_id'] ?? null) === $cash['id'] && ($source['projection_before'] ?? null) === $cash['posted_balance']
                && ($source['projection_after'] ?? null) === (string) $after && ($source['cash_version_before'] ?? null) === $cash['version']
                && ($source['cash_version_after'] ?? null) === $cash['version'] + 1, 'CORRECTION_CASH_PROJECTION');
        } else {
            foreach (['cash_effect_session_id', 'projection_before', 'projection_after', 'cash_version_before', 'cash_version_after'] as $field) {
                Guard::check(($source[$field] ?? null) === null, 'CORRECTION_UNAPPLIED_CASH_FIELDS');
            }
        }
    }

    /**
     * @param  array<string,mixed>  $source
     * @param  array<array-key,array<string,mixed>>  $expected
     */
    private function effects(array $source, ReceiptGraph $graph, array $expected): void
    {
        $effects = array_values(array_filter($graph->effects, fn (array $r): bool => $r['correction_id'] === $source['id']));
        $entries = array_values(array_filter($graph->entries, fn (array $r): bool => ($r['settlement_correction_id'] ?? null) === $source['id'] || ($r['source_id'] ?? null) === $source['id']));
        usort($effects, fn (array $a, array $b): int => strcmp($a['account_id'], $b['account_id']));
        Guard::check(count($effects) === count($expected) && count($entries) === count($expected), 'CORRECTION_EFFECT_COMPLETENESS');
        $entries = Guard::indexed($entries);
        $accounts = Guard::indexed($graph->accounts);
        foreach ($effects as $index => $effect) {
            foreach ($expected[$index] as $field => $value) {
                Guard::check(($effect[$field] ?? null) === $value, 'CORRECTION_EFFECT_PLAN');
            }
            Guard::check(($effect['line_no'] ?? null) === $index + 1 && ($effect['root_id'] ?? null) === $source['root_id']
                && ($effect['receipt_id'] ?? null) === $source['receipt_id'] && $effect['site_id'] === $source['site_id']
                && $effect['posting_shift_id'] === $source['posting_shift_id'] && $effect['posting_period_id'] === $source['posting_period_id'], 'CORRECTION_EFFECT_SCOPE');
            Guard::version($effect['version_after']);
            Guard::check(Guard::money($effect['sequence_after'])->isLessThanOrEqualTo('18446744073709551615'), 'CORRECTION_ACCOUNT_SEQUENCE');
            $account = $accounts[$effect['account_id']] ?? [];
            Guard::check(($account['customer_id'] ?? null) === $effect['customer_id'] && ($account['site_id'] ?? null) === $source['site_id']
                && ($account['initialization_status'] ?? null) === 'READY' && ($account['version'] ?? 0) >= $effect['version_after'], 'CORRECTION_ACCOUNT_SCOPE');
            $entry = $entries[$effect['entry_id'] ?? ''] ?? [];
            foreach (['account_id', 'customer_id', 'site_id', 'signed_amount', 'balance_before', 'balance_after'] as $field) {
                Guard::check(($entry[$field] ?? null) === $effect[$field], 'CORRECTION_ENTRY_FACTS');
            }
            Guard::check(($entry['settlement_correction_id'] ?? null) === $source['id'] && ($entry['settlement_correction_effect_id'] ?? null) === $effect['id']
                && ($entry['correction_effect_no'] ?? null) === $effect['line_no'] && ($entry['source_type'] ?? null) === 'SETTLEMENT_CORRECTION'
                && ($entry['source_id'] ?? null) === $source['id'] && ($entry['source_leg'] ?? null) === 'ACCOUNT_EFFECT:'.$effect['line_no']
                && ($entry['entry_type'] ?? null) === 'CORRECTION' && ($entry['sequence'] ?? null) === $effect['sequence_after']
                && ($entry['actor_id'] ?? null) === $source['approved_by'] && ($entry['shift_id'] ?? null) === $source['posting_shift_id']
                && ($entry['business_period_id'] ?? null) === $source['posting_period_id'], 'CORRECTION_ENTRY_SOURCE');
            foreach (['opening_receivable_id', 'receivable_adjustment_id', 'payment_receipt_id', 'sale_settlement_snapshot_id', 'reversal_of_id'] as $field) {
                Guard::check(($entry[$field] ?? null) === null, 'CORRECTION_ENTRY_BRANCH');
            }
        }
    }

    /**
     * @param  array<string,mixed>  $source
     * @param  array<array-key,array<string,mixed>>|null  $expected
     */
    private function refund(array $source, ReceiptGraph $graph, ?array $expected): void
    {
        $refunds = array_values(array_filter($graph->refundSources, fn (array $r): bool => $r['correction_id'] === $source['id']));
        $obligations = array_values(array_filter($graph->obligations, fn (array $r): bool => $r['source_id'] === $source['id']));
        Guard::check(count($refunds) === ($expected === null ? 0 : 1) && count($obligations) === count($refunds), 'CORRECTION_REFUND_COMPLETENESS');
        if ($expected === null) {
            return;
        }
        $refund = $refunds[0];
        $obligation = $obligations[0];
        foreach (['amount', 'customer_id', 'beneficiary_kind', 'beneficiary_key', 'recipient_reference'] as $field) {
            Guard::check(($refund[$field] ?? null) === $expected[$field], 'CORRECTION_REFUND_FACTS');
        }
        Guard::check($refund['root_id'] === $source['root_id'] && $refund['receipt_id'] === $source['receipt_id'] && $refund['site_id'] === $source['site_id']
            && ($refund['segment_kind'] ?? null) === 'REFUND_PAYABLE' && ($obligation['receipt_kind'] ?? null) === $source['receipt_kind']
            && ($obligation['source_type'] ?? null) === 'CORRECTION' && ($obligation['correction_refund_source_id'] ?? null) === $refund['id']
            && ($obligation['site_id'] ?? null) === $source['site_id'] && ($obligation['sale_id'] ?? null) === $source['sale_id']
            && ($obligation['request_result_id'] ?? null) === $source['approve_request_result_id'] && ($obligation['approved_by'] ?? null) === $source['approved_by'], 'CORRECTION_REFUND_SCOPE');
        foreach (['customer_id', 'beneficiary_kind', 'beneficiary_key', 'recipient_reference'] as $field) {
            Guard::check(($obligation[$field] ?? null) === $refund[$field], 'CORRECTION_OBLIGATION_BENEFICIARY');
        }
        Guard::check(($obligation['approved_amount'] ?? null) === $refund['amount'] && ($obligation['remaining_amount'] ?? null) === $refund['amount']
            && ($obligation['paid_amount'] ?? null) === '0' && ($obligation['reserved_amount'] ?? null) === '0'
            && ($obligation['version'] ?? null) === 1 && ($obligation['status'] ?? null) === 'APPROVED_PENDING_PAYOUT', 'CORRECTION_OBLIGATION_STATE');
    }
}
