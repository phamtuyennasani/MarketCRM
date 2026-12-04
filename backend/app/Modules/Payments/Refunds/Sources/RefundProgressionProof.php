<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Sources;

use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Modules\Payments\Refunds\Data\CurrentRefundClaim;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Data\RefundCommandResult as Results;
use App\Modules\Payments\Refunds\Data\RefundObligationSnapshot;
use App\Modules\Payments\Refunds\Data\RefundProgressionGraph;
use App\Modules\Payments\Refunds\Data\RefundTerminalPayload;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use Brick\Math\BigInteger;

/** Verifies live transitions against a separately proven immutable origin; posts nothing. */
final class RefundProgressionProof
{
    public function __construct(private RefundClaimProof $claims, private ObligationCreationFacts $creations) {}

    /** @param array<string,mixed> $verifiedCreation */
    public function read(RefundProgressionGraph $graph, array $verifiedCreation): RefundObligationSnapshot
    {
        return $this->verify($graph, $verifiedCreation);
    }

    /** @param array<string,mixed> $verifiedCreation */
    public function assertPosting(RefundProgressionGraph $graph, array $verifiedCreation, CurrentRefundClaim $current): RefundObligationSnapshot
    {
        $obligation = $graph->obligation;
        $matches = 0;
        if ($current->row['id'] === $obligation['request_result_id']) {
            $allowedOperations = $obligation['source_type'] === 'CORRECTION'
                ? [CorrectionSourceProof::APPROVE]
                : [Results::APPROVE, ReceiveSaleReturn::OPERATION];
            Guard::check(in_array($current->row['operation'], $allowedOperations, true)
                && $current->row['actor_user_id'] === $obligation['approved_by'] && $current->row['site_id'] === $obligation['site_id'], 'REFUND_CURRENT_SOURCE');
            $matches++;
        }
        foreach ($graph->intents as $intent) {
            if ($current->row['id'] === $intent['create_request_result_id']) {
                Guard::check($current->row['operation'] === Results::CREATE_INTENT && $intent['status'] === 'PENDING_CONFIRMATION', 'REFUND_CURRENT_SOURCE');
                $matches++;
            }
            if ($current->row['id'] === $intent['finalize_request_result_id']) {
                Guard::check($current->row['operation'] === ($intent['status'] === 'POSTED' ? Results::POST : Results::CANCEL), 'REFUND_CURRENT_SOURCE');
                $matches++;
            }
        }
        Guard::check($matches === 1, 'REFUND_CURRENT_SOURCE');

        return $this->verify($graph, $verifiedCreation, $current);
    }

    /** @param array<string,mixed> $creation */
    private function verify(RefundProgressionGraph $graph, array $creation, ?CurrentRefundClaim $current = null): RefundObligationSnapshot
    {
        $obligation = $graph->obligation;
        Guard::check(Guard::same($creation, $this->creations->project($obligation)), 'REFUND_CREATION_ORIGIN');
        $intents = Guard::indexed($graph->intents);
        $payouts = Guard::indexed($graph->payouts);
        $events = Guard::indexed($graph->cashEvents);
        $requests = Guard::indexed($graph->requests);
        $steps = [];
        $usedPayouts = [];
        $usedEvents = [];
        $usedClaims = [$obligation['request_result_id'] => true];
        foreach ($intents as $intent) {
            foreach (['obligation_id' => 'id', 'site_id' => 'site_id', 'beneficiary_kind' => 'beneficiary_kind', 'beneficiary_key' => 'beneficiary_key', 'recipient_reference' => 'recipient_reference'] as $field => $origin) {
                Guard::check(($intent[$field] ?? null) === $obligation[$origin], 'REFUND_INTENT_SCOPE');
            }
            foreach (['cash_session_id', 'shift_id', 'business_period_id', 'cashier_id', 'created_by', 'create_request_result_id'] as $field) {
                Guard::check(Guard::uuid($intent[$field] ?? null), 'REFUND_INTENT_IDENTITY');
            }
            Guard::check($intent['cashier_id'] === $intent['created_by'] && Guard::money($intent['amount'])->isPositive()
                && in_array($intent['status'], ['PENDING_CONFIRMATION', 'POSTED', 'CANCELLED'], true), 'REFUND_INTENT_IDENTITY');
            Guard::utc($intent['created_at']);
            $payload = PayoutIntentData::from(['schema' => 1, 'obligation_id' => $obligation['id'], 'expected_version' => $intent['created_obligation_version_before'],
                'expected_shift_id' => $intent['shift_id'], 'amount' => $intent['amount'], 'method' => 'CASH', 'delivery_reference' => $intent['delivery_reference']])->payload();
            $this->claims->claim($intent, $requests, 'create_request_result_id', Results::CREATE_INTENT, $intent['created_by'],
                $intent['id'], Results::fromSourceFacts($intent, Results::CREATE_INTENT), RefundClaimProof::payloadHash($intent['site_id'], $payload), $current);
            $usedClaims[$intent['create_request_result_id']] = true;
            $this->step($steps, $intent['created_obligation_version_before'], ['kind' => 'CREATE', 'intent' => $intent]);
            if ($intent['status'] === 'PENDING_CONFIRMATION') {
                Guard::check($intent['version'] === 1, 'REFUND_INTENT_PHASE');
                foreach (['payout_id', 'cancelled_by', 'finalized_by', 'finalize_request_result_id', 'finalized_at', 'finalized_obligation_version_before',
                    'finalized_obligation_version_after', 'finalized_reserved_before', 'finalized_reserved_after', 'confirmed_not_delivered', 'finalization_reason'] as $field) {
                    Guard::check(array_key_exists($field, $intent) && $intent[$field] === null, 'REFUND_INTENT_PHASE');
                }

                continue;
            }
            Guard::check($intent['version'] === 2 && Guard::uuid($intent['finalized_by']) && Guard::uuid($intent['finalize_request_result_id']), 'REFUND_INTENT_PHASE');
            Guard::utc($intent['finalized_at']);
            $kind = $intent['status'] === 'POSTED' ? 'POST' : 'CANCEL';
            $this->step($steps, $intent['finalized_obligation_version_before'], ['kind' => $kind, 'intent' => $intent]);
            if ($kind === 'CANCEL') {
                Guard::check($intent['payout_id'] === null && $intent['cancelled_by'] === $intent['finalized_by']
                    && $intent['confirmed_not_delivered'] === true && is_string($intent['finalization_reason']) && trim($intent['finalization_reason']) !== '', 'REFUND_CANCEL_PROOF');
                $this->claims->claim($intent, $requests, 'finalize_request_result_id', Results::CANCEL, $intent['cancelled_by'], $intent['id'],
                    Results::fromSourceFacts($intent, Results::CANCEL), RefundClaimProof::payloadHash($intent['site_id'], RefundTerminalPayload::fromSourceFacts($intent, Results::CANCEL)), $current);
            } else {
                Guard::check($intent['finalized_by'] === $intent['cashier_id'] && $intent['cancelled_by'] === null
                    && $intent['confirmed_not_delivered'] === null && $intent['finalization_reason'] === null, 'REFUND_PAYOUT_OWNER');
                $payout = $payouts[$intent['payout_id'] ?? ''] ?? null;
                Guard::check($payout !== null && ! isset($usedPayouts[$payout['id']]), 'REFUND_PAYOUT_COMPLETENESS');
                $event = $events[$payout['cash_event_id'] ?? ''] ?? null;
                Guard::check($event !== null && ! isset($usedEvents[$event['id']]), 'REFUND_PAYOUT_EVENT');
                $this->payout($payout, $intent, $event);
                $this->claims->claim($payout, $requests, 'request_result_id', Results::POST, $payout['cashier_id'], $payout['id'],
                    Results::fromSourceFacts($payout, Results::POST), RefundClaimProof::payloadHash($payout['site_id'], RefundTerminalPayload::fromSourceFacts($payout, Results::POST)), $current);
                $usedPayouts[$payout['id']] = true;
                $usedEvents[$event['id']] = true;
            }
            $usedClaims[$intent['finalize_request_result_id']] = true;
        }
        Guard::check(count($usedPayouts) === count($payouts) && count($usedEvents) === count($events), 'REFUND_ORPHAN_PAYOUT');
        ksort($steps, SORT_NUMERIC);
        $version = 1;
        $paid = BigInteger::zero();
        $reserved = BigInteger::zero();
        $active = [];
        foreach ($steps as $before => $step) {
            Guard::check($before === $version, 'REFUND_TRANSITION_CHAIN');
            $intent = $step['intent'];
            $amount = Guard::money($intent['amount']);
            if ($step['kind'] === 'CREATE') {
                Guard::check(! isset($active[$intent['id']]) && $intent['created_obligation_version_after'] === $version + 1
                    && Guard::money($intent['created_reserved_before'])->isEqualTo($reserved)
                    && Guard::money($intent['created_reserved_after'])->isEqualTo($reserved->plus($amount))
                    && BigInteger::of($version)->plus(count($active) + 2)->isLessThanOrEqualTo(4294967295), 'REFUND_CREATE_TRANSITION');
                $active[$intent['id']] = true;
                $reserved = $reserved->plus($amount);
            } else {
                Guard::check(isset($active[$intent['id']]) && $intent['finalized_obligation_version_after'] === $version + 1
                    && Guard::money($intent['finalized_reserved_before'])->isEqualTo($reserved)
                    && Guard::money($intent['finalized_reserved_after'])->isEqualTo($reserved->minus($amount)), 'REFUND_TERMINAL_TRANSITION');
                if ($step['kind'] === 'POST') {
                    $payout = $payouts[$intent['payout_id']];
                    Guard::check($payout['obligation_version_before'] === $version && $payout['obligation_version_after'] === $version + 1
                        && Guard::money($payout['paid_before'])->isEqualTo($paid)
                        && Guard::money($payout['remaining_before'])->isEqualTo(Guard::money($creation['approved_amount'])->minus($paid))
                        && Guard::money($payout['reserved_before'])->isEqualTo($reserved), 'REFUND_PAYOUT_BEFORE');
                    $paid = $paid->plus($payout['amount']);
                    Guard::check(Guard::money($payout['paid_after'])->isEqualTo($paid)
                        && Guard::money($payout['remaining_after'])->isEqualTo(Guard::money($creation['approved_amount'])->minus($paid))
                        && Guard::money($payout['reserved_after'])->isEqualTo($reserved->minus($amount)), 'REFUND_PAYOUT_AFTER');
                }
                unset($active[$intent['id']]);
                $reserved = $reserved->minus($amount);
            }
            $version++;
            Guard::check(! $reserved->isNegative() && $paid->plus($reserved)->isLessThanOrEqualTo($creation['approved_amount']), 'REFUND_OBLIGATION_LIMIT');
        }
        $remaining = Guard::money($creation['approved_amount'])->minus($paid);
        $status = $remaining->isZero() ? 'SETTLED' : ($paid->isZero() ? 'APPROVED_PENDING_PAYOUT' : 'PARTIALLY_PAID');
        Guard::check($version === $obligation['version'] && $paid->isEqualTo($obligation['paid_amount']) && $remaining->isEqualTo($obligation['remaining_amount'])
            && $reserved->isEqualTo($obligation['reserved_amount']) && $status === $obligation['status']
            && BigInteger::of($version)->plus(count($active))->isLessThanOrEqualTo(4294967295), 'REFUND_OBLIGATION_PROJECTION');
        foreach ($requests as $request) {
            if (isset($usedClaims[$request['id']])) {
                continue;
            }
            $this->alias($request, $intents, $payouts);
        }
        ksort($intents, SORT_STRING);
        ksort($payouts, SORT_STRING);

        return new RefundObligationSnapshot($creation, ['id' => $obligation['id'], 'site_id' => $obligation['site_id'],
            'approved_amount' => $creation['approved_amount'], 'paid_amount' => (string) $paid, 'remaining_amount' => (string) $remaining,
            'reserved_amount' => (string) $reserved, 'available_amount' => (string) $remaining->minus($reserved),
            'status' => $status, 'version' => $version, 'pending_count' => count($active)], array_values($intents), array_values($payouts), $graph->lockIds);
    }

    /** @param array<int,array{kind:string,intent:array<string,mixed>}> $steps
     * @param  array{kind:string,intent:array<string,mixed>}  $step
     */
    private function step(array &$steps, mixed $before, array $step): void
    {
        $before = Guard::version($before);
        Guard::check(! isset($steps[$before]), 'REFUND_TRANSITION_DUPLICATE');
        $steps[$before] = $step;
    }

    /** @param array<string,mixed> $payout
     * @param  array<string,mixed>  $intent
     * @param  array<string,mixed>  $event
     */
    private function payout(array $payout, array $intent, array $event): void
    {
        Guard::check($payout['status'] === 'POSTED' && $payout['method'] === 'CASH' && $payout['cash_event_type'] === 'REFUND_PAYOUT'
            && $payout['payout_intent_id'] === $intent['id'] && $payout['request_result_id'] === $intent['finalize_request_result_id']
            && $payout['intent_amount'] === $intent['amount'], 'REFUND_PAYOUT_SCOPE');
        foreach (['obligation_id', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'cashier_id', 'beneficiary_kind', 'beneficiary_key', 'recipient_reference', 'delivery_reference'] as $field) {
            Guard::check($payout[$field] === $intent[$field], 'REFUND_PAYOUT_SCOPE');
        }
        $actual = Guard::money($payout['amount']);
        Guard::check($actual->isPositive() && $actual->isLessThanOrEqualTo($intent['amount']) && $payout['cash_signed_amount'] === (string) $actual->negated(), 'REFUND_ACTUAL_AMOUNT');
        $partial = $actual->isLessThan($intent['amount']);
        Guard::check($partial ? ($payout['remainder_not_delivered'] === true && is_string($payout['remainder_reason']) && trim($payout['remainder_reason']) !== '')
            : ($payout['remainder_not_delivered'] === false && $payout['remainder_reason'] === null), 'REFUND_REMAINDER_PROOF');
        Guard::check(Guard::money($payout['cash_balance_before'])->minus($actual)->isEqualTo(Guard::money($payout['cash_balance_after']))
            && Guard::version($payout['cash_version_after']) === Guard::version($payout['cash_version_before']) + 1
            && Guard::sequence($payout['cash_sequence_before'])->plus(1)->isEqualTo(Guard::sequence($payout['cash_sequence_after'])), 'REFUND_PAYOUT_CASH_COUNTERS');
        Guard::check(($event['refund_payout_id'] ?? null) === $payout['id'] && $event['source_type'] === 'REFUND_PAYOUT'
            && $event['source_id'] === $payout['id'] && $event['event_type'] === 'REFUND_PAYOUT' && $event['signed_amount'] === $payout['cash_signed_amount']
            && $event['sequence'] === $payout['cash_sequence_after'] && $event['actor_id'] === $payout['cashier_id']
            && $event['cash_source_use_id'] === null && $event['payment_receipt_id'] === null, 'REFUND_PAYOUT_EVENT');
        foreach (['cash_session_id', 'site_id', 'shift_id', 'business_period_id'] as $field) {
            Guard::check($event[$field] === $payout[$field], 'REFUND_PAYOUT_EVENT');
        }
        Guard::utc($payout['paid_at']);
        Guard::utc($payout['posted_at']);
        Guard::utc($event['posted_at']);
    }

    /** @param array<string,mixed> $request
     * @param  array<string,array<string,mixed>>  $intents
     * @param  array<string,array<string,mixed>>  $payouts
     */
    private function alias(array $request, array $intents, array $payouts): void
    {
        $operation = $request['operation'] ?? null;
        $source = $operation === Results::POST ? ($payouts[$request['result_reference'] ?? ''] ?? null)
            : ($operation === Results::CANCEL ? ($intents[$request['result_reference'] ?? ''] ?? null) : null);
        Guard::check($source !== null && $request['posted_at'] !== null && $request['site_id'] === $source['site_id']
            && $request['actor_user_id'] === ($operation === Results::POST ? $source['cashier_id'] : $source['cancelled_by'])
            && is_array($request['result_payload']) && Guard::same($request['result_payload'], Results::fromSourceFacts($source, $operation))
            && $request['payload_hash'] === RefundClaimProof::payloadHash($source['site_id'], RefundTerminalPayload::fromSourceFacts($source, $operation)), 'REFUND_ALIAS_PROOF');
        Guard::utc($request['posted_at']);
    }
}
