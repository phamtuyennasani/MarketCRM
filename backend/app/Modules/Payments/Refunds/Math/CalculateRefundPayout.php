<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Math;

use Brick\Math\BigInteger;

final class CalculateRefundPayout
{
    /** @return array<string,mixed> */
    public function inspect(RefundPayoutData $data): array
    {
        ['obligation' => $obligation, 'cash' => $cash, 'intents' => $intents] = $data->facts;
        if ($obligation['site_id'] !== $cash['site_id']) {
            throw new RefundError('REFUND_SCOPE_MISMATCH');
        }
        $paid = BigInteger::zero();
        $obligationReserved = BigInteger::zero();
        $cashReserved = BigInteger::zero();
        $obligationPending = 0;
        $cashPending = 0;
        $ids = [];
        $payoutIds = [];
        $otherIds = [];
        foreach ($data->facts['other_cash_reservations'] as $reservation) {
            if (isset($otherIds[$reservation['id']]) || $reservation['site_id'] !== $cash['site_id']
                || $reservation['cash_session_id'] !== $cash['id'] || $reservation['reserved_amount'] === '0') {
                throw new RefundError('REFUND_STATE_INCONSISTENT');
            }
            $otherIds[$reservation['id']] = true;
            $cashReserved = $cashReserved->plus($reservation['reserved_amount']);
            $cashPending++;
        }
        foreach ($intents as $intent) {
            if (isset($ids[$intent['id']]) || $intent['site_id'] !== $obligation['site_id'] || $intent['reserved_amount'] === '0'
                || ($intent['obligation_id'] !== $obligation['id'] && $intent['cash_session_id'] !== $cash['id'])) {
                throw new RefundError('REFUND_STATE_INCONSISTENT');
            }
            $ids[$intent['id']] = true;
            $sameObligation = $intent['obligation_id'] === $obligation['id'];
            $sameCash = $intent['cash_session_id'] === $cash['id'];
            if ($sameObligation && ($intent['beneficiary_kind'] !== $obligation['beneficiary_kind'] || $intent['beneficiary_key'] !== $obligation['beneficiary_key'])) {
                throw new RefundError('REFUND_BENEFICIARY_MISMATCH');
            }
            if ($intent['status'] === 'POSTED') {
                $actual = $intent['actual_amount'] === null ? null : BigInteger::of($intent['actual_amount']);
                $partial = $actual !== null && $actual->isLessThan($intent['reserved_amount']);
                if ($intent['payout_id'] === null || $actual === null || $actual->isZero() || $actual->isGreaterThan($intent['reserved_amount'])
                    || $intent['not_delivered'] || $intent['cancellation_reason'] !== null || $intent['version'] !== 2 || isset($payoutIds[$intent['payout_id']])
                    || ($partial ? (! $intent['remainder_not_delivered'] || $intent['remainder_reason'] === null) : ($intent['remainder_not_delivered'] || $intent['remainder_reason'] !== null))) {
                    throw new RefundError('REFUND_STATE_INCONSISTENT');
                }
                $payoutIds[$intent['payout_id']] = true;
                if ($sameObligation) {
                    $paid = $paid->plus($actual);
                }
            } else {
                if ($intent['payout_id'] !== null || $intent['actual_amount'] !== null || $intent['remainder_not_delivered'] || $intent['remainder_reason'] !== null
                    || ($intent['status'] === 'CANCELLED' ? (! $intent['not_delivered'] || $intent['cancellation_reason'] === null || $intent['version'] !== 2) : ($intent['not_delivered'] || $intent['cancellation_reason'] !== null || $intent['version'] !== 1))) {
                    throw new RefundError('REFUND_STATE_INCONSISTENT');
                }
                if ($intent['status'] === 'PENDING_CONFIRMATION') {
                    if ($sameObligation) {
                        $obligationReserved = $obligationReserved->plus($intent['reserved_amount']);
                        $obligationPending++;
                    }
                    if ($sameCash) {
                        $cashReserved = $cashReserved->plus($intent['reserved_amount']);
                        $cashPending++;
                    }
                }
            }
        }
        $approved = BigInteger::of($obligation['approved_amount']);
        $remaining = $approved->minus($paid);
        $cashAvailable = BigInteger::of($cash['posted_balance'])->minus($cashReserved);
        $available = $remaining->minus($obligationReserved);
        if ($approved->isZero() || ! $paid->isEqualTo($obligation['paid_amount']) || ! $remaining->isEqualTo($obligation['remaining_amount'])
            || ! $obligationReserved->isEqualTo($obligation['reserved_amount']) || $available->isNegative() || $cashAvailable->isNegative()
            || $obligation['status'] !== $this->status($paid, $remaining)) {
            throw new RefundError('REFUND_STATE_INCONSISTENT');
        }
        RefundNumbers::capacity($obligation['version'], $obligationPending, 'obligation.version');
        RefundNumbers::capacity($cash['version'], $cashPending, 'cash.version');
        RefundNumbers::sequenceCapacity(BigInteger::of($cash['sequence']), $cashPending);

        return ['paid_amount' => (string) $paid, 'remaining_amount' => (string) $remaining,
            'reserved_amount' => (string) $obligationReserved, 'available_amount' => (string) $available,
            'cash_reserved_amount' => (string) $cashReserved, 'cash_available_amount' => (string) $cashAvailable,
            'obligation_pending_count' => $obligationPending, 'cash_pending_count' => $cashPending,
            'status' => $obligation['status']];
    }

    /** @param array<string,mixed> $command
     * @return array<string,mixed>
     */
    public function transition(RefundPayoutData $data, array $command): array
    {
        $n = RefundNumbers::class;
        $n::shape($command, ['operation', 'intent_id', 'amount', 'actual_amount', 'method', 'beneficiary_kind', 'beneficiary_key', 'expected_obligation_version', 'expected_cash_version', 'expected_intent_version', 'confirmed_not_delivered', 'cancellation_reason', 'remainder_not_delivered', 'remainder_reason'], 'command');
        $n::enum($command['operation'], ['CREATE', 'CONFIRM', 'CANCEL'], 'command.operation');
        $n::id($command['intent_id'], 'command.intent_id');
        $amount = $n::money($command['amount'], 'command.amount');
        $n::version($command['expected_obligation_version'], 'command.expected_obligation_version');
        $n::version($command['expected_cash_version'], 'command.expected_cash_version');
        if ($command['expected_intent_version'] !== null) {
            $n::version($command['expected_intent_version'], 'command.expected_intent_version');
        }
        if (! is_bool($command['confirmed_not_delivered']) || ! is_bool($command['remainder_not_delivered'])) {
            throw new RefundError('REFUND_DATA_INVALID', 422, 'command.confirmed_not_delivered');
        }
        $actual = $command['actual_amount'] === null ? null : $n::money($command['actual_amount'], 'command.actual_amount');
        if ($command['remainder_reason'] !== null) {
            $n::text($command['remainder_reason'], 'command.remainder_reason');
        }
        if ($command['cancellation_reason'] !== null) {
            $n::text($command['cancellation_reason'], 'command.cancellation_reason');
        }
        RefundPayoutData::beneficiary($command, 'command');
        if ($command['method'] !== 'CASH') {
            throw new RefundError('PAYMENT_METHOD_UNSUPPORTED');
        }
        ['obligation' => $obligation, 'cash' => $cash, 'intents' => $intents] = $data->facts;
        $state = $this->inspect($data);
        if ($command['beneficiary_kind'] !== $obligation['beneficiary_kind'] || $command['beneficiary_key'] !== $obligation['beneficiary_key']) {
            throw new RefundError('REFUND_BENEFICIARY_MISMATCH');
        }
        if ($amount->isZero()) {
            throw new RefundError('REFUND_AMOUNT_INVALID');
        }
        $intent = null;
        foreach ($intents as $known) {
            if ($known['id'] === $command['intent_id']) {
                $intent = $known;
                break;
            }
        }
        $operation = $command['operation'];
        if ($operation !== 'CREATE') {
            if ($intent === null || $intent['obligation_id'] !== $obligation['id'] || $intent['cash_session_id'] !== $cash['id']) {
                throw new RefundError('REFUND_INTENT_SCOPE_MISMATCH');
            }
            if ($intent['reserved_amount'] !== $command['amount']) {
                throw new RefundError('REFUND_ACTUAL_AMOUNT_MISMATCH');
            }
            if ($operation === 'CONFIRM' && $intent['status'] === 'POSTED'
                && ($intent['actual_amount'] !== $command['actual_amount'] || $intent['remainder_not_delivered'] !== $command['remainder_not_delivered'] || $intent['remainder_reason'] !== $command['remainder_reason'] || $command['confirmed_not_delivered'] || $command['cancellation_reason'] !== null)) {
                throw new RefundError('REFUND_INTENT_FACTS_CHANGED', 409);
            }
            if ($operation === 'CANCEL' && $intent['status'] === 'CANCELLED' && $intent['cancellation_reason'] !== $command['cancellation_reason']) {
                throw new RefundError('REFUND_INTENT_FACTS_CHANGED', 409);
            }
            if (($operation === 'CONFIRM' && $intent['status'] === 'POSTED') || ($operation === 'CANCEL' && $intent['status'] === 'CANCELLED' && $command['confirmed_not_delivered'] && $command['cancellation_reason'] !== null && $actual === null && ! $command['remainder_not_delivered'] && $command['remainder_reason'] === null)) {
                return $this->result($state, $obligation, $cash, $intent['status'], $intent['version'], true, $intent['payout_id']);
            }
            if ($intent['status'] !== 'PENDING_CONFIRMATION') {
                throw new RefundError('REFUND_INTENT_FINALIZED', 409);
            }
            if ($intent['version'] !== $command['expected_intent_version']) {
                throw new RefundError('REFUND_INTENT_CHANGED', 409);
            }
        } elseif ($intent !== null) {
            throw new RefundError('REFUND_INTENT_ALREADY_EXISTS', 409);
        } elseif ($command['expected_intent_version'] !== null) {
            throw new RefundError('REFUND_DATA_INVALID', 422, 'command.expected_intent_version');
        }
        if ($obligation['version'] !== $command['expected_obligation_version'] || $cash['version'] !== $command['expected_cash_version']) {
            throw new RefundError('REFUND_CONTEXT_CHANGED', 409);
        }
        if ($cash['state'] !== 'OPEN' || $cash['shift_status'] !== 'OPEN') {
            throw new RefundError('REFUND_SHIFT_NOT_OPEN', 409);
        }
        if ($operation === 'CREATE') {
            if ($command['confirmed_not_delivered'] || $command['cancellation_reason'] !== null || $actual !== null || $command['remainder_not_delivered'] || $command['remainder_reason'] !== null || $obligation['status'] === 'SETTLED') {
                throw new RefundError('REFUND_OBLIGATION_NOT_PAYABLE', 409);
            }
            if ($amount->isGreaterThan($state['available_amount'])) {
                throw new RefundError('REFUND_OBLIGATION_RESERVED', 409);
            }
            if ($amount->isGreaterThan($state['cash_available_amount'])) {
                throw new RefundError('REFUND_CASH_INSUFFICIENT', 409);
            }
            $n::capacity($obligation['version'], $state['obligation_pending_count'] + 2, 'obligation.version');
            $n::capacity($cash['version'], $state['cash_pending_count'] + 1, 'cash.version');
            $n::sequenceCapacity(BigInteger::of($cash['sequence']), $state['cash_pending_count'] + 1);
            $result = $this->result($state, $obligation, $cash, 'PENDING_CONFIRMATION', 1);
            $result['reserved_amount_after'] = (string) BigInteger::of($state['reserved_amount'])->plus($amount);
            $result['available_amount_after'] = (string) BigInteger::of($state['available_amount'])->minus($amount);
            $result['cash_reserved_amount_after'] = (string) BigInteger::of($state['cash_reserved_amount'])->plus($amount);
            $result['cash_available_amount_after'] = (string) BigInteger::of($state['cash_available_amount'])->minus($amount);
        } else {
            if ($operation === 'CANCEL' && (! $command['confirmed_not_delivered'] || $command['cancellation_reason'] === null || $actual !== null || $command['remainder_not_delivered'] || $command['remainder_reason'] !== null)) {
                throw new RefundError('REFUND_NON_DELIVERY_CONFIRMATION_REQUIRED', 409);
            }
            if ($operation === 'CONFIRM' && ($command['confirmed_not_delivered'] || $command['cancellation_reason'] !== null)) {
                throw new RefundError('REFUND_DATA_INVALID', 422, 'command.confirmed_not_delivered');
            }
            if ($operation === 'CONFIRM') {
                if ($actual === null || $actual->isZero() || $actual->isGreaterThan($amount)) {
                    throw new RefundError('REFUND_ACTUAL_AMOUNT_INVALID');
                }
                $partial = $actual->isLessThan($amount);
                if ($partial ? (! $command['remainder_not_delivered'] || $command['remainder_reason'] === null) : ($command['remainder_not_delivered'] || $command['remainder_reason'] !== null)) {
                    throw new RefundError('REFUND_REMAINDER_CONFIRMATION_REQUIRED', 409);
                }
            }
            $n::capacity($obligation['version'], 1, 'obligation.version');
            $result = $this->result($state, $obligation, $cash, $operation === 'CONFIRM' ? 'POSTED' : 'CANCELLED', 2);
            $result['reserved_amount_after'] = (string) BigInteger::of($state['reserved_amount'])->minus($amount);
            $result['cash_reserved_amount_after'] = (string) BigInteger::of($state['cash_reserved_amount'])->minus($amount);
            if ($operation === 'CONFIRM') {
                $n::capacity($cash['version'], 1, 'cash.version');
                $n::sequenceCapacity(BigInteger::of($cash['sequence']), 1);
                $paid = BigInteger::of($state['paid_amount'])->plus($actual);
                $remaining = BigInteger::of($state['remaining_amount'])->minus($actual);
                $result['paid_amount_after'] = (string) $paid;
                $result['remaining_amount_after'] = (string) $remaining;
                $result['status_after'] = $this->status($paid, $remaining);
                $result['cash_balance_after'] = (string) BigInteger::of($cash['posted_balance'])->minus($actual);
                $result['cash_delta'] = (string) $actual->negated();
                $result['payout_amount'] = (string) $actual;
                $released = $amount->minus($actual);
                $result['available_amount_after'] = (string) BigInteger::of($state['available_amount'])->plus($released);
                $result['cash_available_amount_after'] = (string) BigInteger::of($state['cash_available_amount'])->plus($released);
                $result['cash_version_after']++;
                $result['cash_sequence_after'] = (string) BigInteger::of($cash['sequence'])->plus(1);
            } else {
                $result['available_amount_after'] = (string) BigInteger::of($state['available_amount'])->plus($amount);
                $result['cash_available_amount_after'] = (string) BigInteger::of($state['cash_available_amount'])->plus($amount);
            }
        }
        $result['obligation_version_after']++;

        return $result;
    }

    /** @param array{debt_cancel_amount:string,paid_amount:string,reserved_amount:string} $facts */
    public function assertSimpleReversalAllowed(array $facts): void
    {
        RefundNumbers::shape($facts, ['debt_cancel_amount', 'paid_amount', 'reserved_amount'], 'source_change');
        foreach ($facts as $field => $amount) {
            if (! RefundNumbers::money($amount, $field)->isZero()) {
                throw new RefundError('REFUND_LINKED_RECONCILIATION_REQUIRED', 409, $field);
            }
        }
    }

    /** Validation only: a typed upstream writer supplies its proven mutation; this posts nothing.
     * @return array<string,mixed>
     */
    public function cashMutationGuard(RefundPayoutData $data, string $signedDelta, int $versionIncrements, int $sequenceIncrements): array
    {
        if (preg_match('/\A(?:0|[1-9][0-9]{0,19}|-[1-9][0-9]{0,19})\z/D', $signedDelta) !== 1
            || ! in_array($versionIncrements, [0, 1], true) || ! in_array($sequenceIncrements, [0, 1], true)
            || ($signedDelta !== '0' && $versionIncrements !== 1) || $sequenceIncrements > $versionIncrements) {
            throw new RefundError('REFUND_DATA_INVALID', 422, 'cash_mutation');
        }
        $state = $this->inspect($data);
        $cash = $data->facts['cash'];
        $balance = BigInteger::of($cash['posted_balance'])->plus($signedDelta);
        if ($balance->isLessThan($state['cash_reserved_amount'])) {
            throw new RefundError('REFUND_CASH_INSUFFICIENT', 409);
        }
        if ($balance->isGreaterThan(RefundNumbers::MAX_MONEY)) {
            throw new RefundError('PAYMENT_LIMIT_EXCEEDED', 422, 'cash.posted_balance');
        }
        RefundNumbers::capacity($cash['version'], $state['cash_pending_count'] + $versionIncrements, 'cash.version');
        RefundNumbers::sequenceCapacity(BigInteger::of($cash['sequence']), $state['cash_pending_count'] + $sequenceIncrements);

        return ['balance_after' => (string) $balance, 'available_after' => (string) $balance->minus($state['cash_reserved_amount']),
            'version_after' => $cash['version'] + $versionIncrements, 'sequence_after' => (string) BigInteger::of($cash['sequence'])->plus($sequenceIncrements)];
    }

    private function status(BigInteger $paid, BigInteger $remaining): string
    {
        return $remaining->isZero() ? 'SETTLED' : ($paid->isZero() ? 'APPROVED_PENDING_PAYOUT' : 'PARTIALLY_PAID');
    }

    /** @param array<string,mixed> $state
     * @param  array<string,mixed>  $obligation
     * @param  array<string,mixed>  $cash
     * @return array<string,mixed>
     */
    private function result(array $state, array $obligation, array $cash, string $intentStatus, int $intentVersion, bool $replay = false, ?string $payoutId = null): array
    {
        return ['replay' => $replay, 'intent_status_after' => $intentStatus, 'intent_version_after' => $intentVersion,
            'status_after' => $state['status'], 'paid_amount_after' => $state['paid_amount'], 'remaining_amount_after' => $state['remaining_amount'],
            'reserved_amount_after' => $state['reserved_amount'], 'available_amount_after' => $state['available_amount'],
            'cash_reserved_amount_after' => $state['cash_reserved_amount'], 'cash_available_amount_after' => $state['cash_available_amount'],
            'cash_balance_after' => $cash['posted_balance'], 'obligation_version_after' => $obligation['version'],
            'cash_version_after' => $cash['version'], 'cash_sequence_after' => $cash['sequence'],
            'payout_id' => $payoutId, 'payout_amount' => '0', 'cash_delta' => '0', 'debt_delta' => '0', 'revenue_delta' => '0', 'stock_delta' => '0'];
    }
}
