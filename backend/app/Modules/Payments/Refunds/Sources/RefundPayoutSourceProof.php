<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Sources;

use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Services\CashReservationState;
use App\Modules\Payments\Refunds\Services\RefundCalculations;
use App\Modules\Payments\Refunds\Services\RefundObligationState;
use App\Modules\Payments\Refunds\Services\RefundPayoutFacts;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CommandContext;

/** One typed staged payout leg, recomputed from a fully proven committed prefix. */
final class RefundPayoutSourceProof
{
    public function __construct(private RefundRows $rows, private RefundObligationState $obligations, private CashReservationState $cash,
        private RefundPayoutFacts $facts, private RefundCalculations $calculations) {}

    /** @return array<string,mixed> */
    public function postingCash(string $payoutId, CommandContext $context, string $connection = 'mysql'): array
    {
        $obligation = $this->obligations->beforePostingPayout($payoutId, $context, $connection);
        $reservations = $this->cash->beforePostingPayout($payoutId, $context, $connection);
        $payout = $this->rows->row('refund_payouts', $payoutId, $connection, true);
        $intent = null;
        foreach ($obligation->intents as $candidate) {
            if ($candidate['id'] === $payout['payout_intent_id']) {
                $intent = $candidate;
                break;
            }
        }
        Guard::check($intent !== null && $intent['status'] === 'PENDING_CONFIRMATION' && $intent['version'] === 1
            && $intent['cashier_id'] === $context->actorUserId && $payout['cashier_id'] === $context->actorUserId
            && $payout['method'] === 'CASH' && $payout['cash_event_type'] === 'REFUND_PAYOUT', 'REFUND_STAGED_PAYOUT');
        foreach (['obligation_id', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'cashier_id', 'beneficiary_kind',
            'beneficiary_key', 'recipient_reference', 'delivery_reference'] as $field) {
            Guard::check($payout[$field] === $intent[$field], 'REFUND_STAGED_SCOPE');
        }
        Guard::check($payout['intent_amount'] === $intent['amount'], 'REFUND_STAGED_SCOPE');
        $facts = $this->facts->make($obligation, $reservations);
        $plan = $this->calculations->payout($facts, ['operation' => 'CONFIRM', 'intent_id' => $intent['id'], 'amount' => $intent['amount'],
            'actual_amount' => $payout['amount'], 'method' => 'CASH', 'beneficiary_kind' => $intent['beneficiary_kind'], 'beneficiary_key' => $intent['beneficiary_key'],
            'expected_obligation_version' => $obligation->current['version'], 'expected_cash_version' => $facts['cash']['version'], 'expected_intent_version' => 1,
            'confirmed_not_delivered' => false, 'cancellation_reason' => null, 'remainder_not_delivered' => $payout['remainder_not_delivered'], 'remainder_reason' => $payout['remainder_reason']]);
        $expected = ['paid_before' => $obligation->current['paid_amount'], 'paid_after' => $plan['paid_amount_after'],
            'remaining_before' => $obligation->current['remaining_amount'], 'remaining_after' => $plan['remaining_amount_after'],
            'reserved_before' => $obligation->current['reserved_amount'], 'reserved_after' => $plan['reserved_amount_after'],
            'obligation_version_before' => $obligation->current['version'], 'obligation_version_after' => $plan['obligation_version_after'],
            'cash_signed_amount' => $plan['cash_delta'], 'cash_balance_before' => $facts['cash']['posted_balance'], 'cash_balance_after' => $plan['cash_balance_after'],
            'cash_version_before' => $facts['cash']['version'], 'cash_version_after' => $plan['cash_version_after'],
            'cash_sequence_before' => $facts['cash']['sequence'], 'cash_sequence_after' => $plan['cash_sequence_after']];
        foreach ($expected as $field => $value) {
            Guard::check($payout[$field] === $value, 'REFUND_STAGED_PLAN');
        }
        Guard::check($this->rows->query($this->rows->connection($connection)->table('cash_events')
            ->where(fn ($q) => $q->where('refund_payout_id', $payoutId)->orWhere(fn ($q) => $q->where('source_type', 'REFUND_PAYOUT')->where('source_id', $payoutId))), true) === [],
            'REFUND_PAYOUT_ALREADY_POSTED');

        return [...$expected, 'payout_id' => $payoutId, 'cash_session_id' => $payout['cash_session_id'], 'site_id' => $payout['site_id'],
            'shift_id' => $payout['shift_id'], 'business_period_id' => $payout['business_period_id'], 'actor_id' => $payout['cashier_id']];
    }
}
