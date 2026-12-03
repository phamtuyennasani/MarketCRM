<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Sources;

use App\Modules\Payments\CashClose\Data\CancelCashFundMovementData;
use App\Modules\Payments\CashClose\Data\CashFundMovementResult as Results;
use App\Modules\Payments\CashClose\Data\ConfirmCashFundMovementData;
use App\Modules\Payments\CashClose\Data\CreateCashFundMovementData;
use App\Modules\Payments\CashClose\Data\CurrentCashMovementClaim;
use App\Modules\Payments\CashClose\Services\CashFundMovementPlan;
use App\Modules\Payments\Refunds\Data\CashReservationSnapshot;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Services\CashProjectionHistory;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;

/** Historical proof has no dependency on current outgoing availability. */
final class CashFundMovementSourceProof
{
    private const array TERMINAL_FIELDS = ['finalized_by', 'finalized_at', 'finalize_request_result_id', 'finalization_manifest',
        'finalization_reason', 'cancelled_by', 'confirmed_not_delivered', 'actual_amount', 'remainder_not_delivered', 'confirmed_by',
        'confirmed_at', 'cash_event_id', 'cash_signed_amount', 'cash_balance_before', 'cash_balance_after',
        'cash_version_before', 'cash_version_after', 'cash_sequence_before', 'cash_sequence_after'];

    private const array IDENTITY_FIELDS = ['id', 'code', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id',
        'movement_kind', 'destination_type', 'giver_id', 'recipient_id', 'amount', 'reason', 'created_by', 'create_request_result_id', 'create_manifest'];

    public function __construct(private RefundRows $rows, private CashMovementClaimProof $claims,
        private CashFundMovementPlan $plans, private CashProjectionHistory $history) {}

    /** @param array<string,mixed> $source */
    public function prove(array $source, string $connection, bool $lock = false, ?CurrentCashMovementClaim $current = null): void
    {
        $this->creation($source, $connection, $lock, $current);
        if ($source['status'] === 'PENDING_CONFIRMATION') {
            $this->pending($source);

            return;
        }
        Guard::check(in_array($source['status'], ['POSTED', 'CANCELLED'], true) && $source['version'] === 2, 'CASH_MOVEMENT_PHASE');
        $manifest = $source['finalization_manifest'];
        $before = $this->before($source);
        Guard::check(is_array($manifest) && ($manifest['schema'] ?? null) === 1
            && is_array($manifest['normalized_payload'] ?? null) && is_array($manifest['plan'] ?? null), 'CASH_MOVEMENT_FINAL_MANIFEST');
        Guard::utc($source['finalized_at']);
        if ($source['status'] === 'CANCELLED') {
            $input = CancelCashFundMovementData::from($manifest['normalized_payload']);
            $plan = $this->plans->cancel($before, $input);
            Guard::check($source['cancelled_by'] === $source['finalized_by'] && $source['confirmed_not_delivered'] === true
                && $source['finalization_reason'] === $input->values['reason'], 'CASH_MOVEMENT_CANCELLATION');
            foreach (array_diff(self::TERMINAL_FIELDS, ['finalized_by', 'finalized_at', 'finalize_request_result_id', 'finalization_manifest',
                'finalization_reason', 'cancelled_by', 'confirmed_not_delivered']) as $field) {
                Guard::check($source[$field] === null, 'CASH_MOVEMENT_CANCELLATION');
            }
            $operation = Results::CANCEL;
        } else {
            $plan = $this->confirmation($source, $connection, $lock);
            $operation = Results::CONFIRM;
            $events = $this->events($source['id'], $connection, $lock);
            Guard::check(count($events) === 1, 'CASH_MOVEMENT_EVENT_COMPLETENESS');
            $event = $events[0];
            foreach (['site_id', 'cash_session_id', 'shift_id', 'business_period_id'] as $field) {
                Guard::check($event[$field] === $source[$field], 'CASH_MOVEMENT_EVENT_SCOPE');
            }
            Guard::check($source['cash_event_id'] === $event['id'] && $event['cash_fund_movement_id'] === $source['id']
                && $event['source_type'] === 'CASH_FUND_MOVEMENT' && $event['source_id'] === $source['id']
                && $event['event_type'] === 'MID_SHIFT_REMITTANCE' && $event['signed_amount'] === $plan['cash_delta']
                && $event['actor_id'] === $source['recipient_id'] && $event['sequence'] === $plan['cash_sequence_after']
                && $event['cash_source_use_id'] === null && $event['payment_receipt_id'] === null && $event['refund_payout_id'] === null
                && $event['event_at'] === $source['confirmed_at'], 'CASH_MOVEMENT_EVENT_SCOPE');
        }
        Guard::check(Guard::same($manifest['plan'], $plan), 'CASH_MOVEMENT_FINAL_PLAN');
        $this->claims->prove($source, 'finalize_request_result_id', $operation, $source['finalized_by'],
            $manifest['normalized_payload'], $connection, $lock, $current);
    }

    /** Only this transaction's one exact POSTING movement can expose its committed before state.
     * @param  array<string,mixed>  $source
     * @return array<string,mixed>
     */
    public function beforePosting(array $source, CurrentCashMovementClaim $current, string $connection): array
    {
        Guard::check($source['status'] === 'POSTING' && $source['version'] === 1 && $source['cash_event_id'] === null
            && $current->row['operation'] === Results::CONFIRM && $source['finalize_request_result_id'] === $current->row['id']
            && $source['recipient_id'] === $current->row['actor_user_id'] && $source['site_id'] === $current->row['site_id'], 'CASH_MOVEMENT_STAGED_SOURCE');
        $this->creation($source, $connection, true);
        $this->confirmation($source, $connection, true);
        $this->claims->prove($source, 'finalize_request_result_id', Results::CONFIRM, $source['recipient_id'],
            $source['finalization_manifest']['normalized_payload'], $connection, true, $current);
        Guard::check($this->events($source['id'], $connection, true) === [], 'CASH_MOVEMENT_ALREADY_POSTED');

        return $this->before($source);
    }

    /** @param array<string,mixed> $source */
    private function creation(array $source, string $connection, bool $lock, ?CurrentCashMovementClaim $current = null): void
    {
        Guard::check($source['movement_kind'] === 'MID_SHIFT_REMITTANCE' && $source['destination_type'] === 'MANAGER'
            && $source['giver_id'] !== $source['recipient_id'] && $source['created_by'] === $source['giver_id']
            && $source['cash_event_type'] === 'MID_SHIFT_REMITTANCE', 'CASH_MOVEMENT_IDENTITY');
        $manifest = $source['create_manifest'];
        Guard::check(is_array($manifest) && ($manifest['schema'] ?? null) === 1 && is_array($manifest['normalized_payload'] ?? null)
            && is_array($manifest['cash'] ?? null) && is_array($manifest['plan'] ?? null), 'CASH_MOVEMENT_CREATE_MANIFEST');
        $input = CreateCashFundMovementData::from($manifest['normalized_payload']);
        foreach (['site_id', 'cash_session_id', 'recipient_id', 'amount', 'reason'] as $field) {
            Guard::check($source[$field] === $input->values[$field], 'CASH_MOVEMENT_CREATE_FACTS');
        }
        Guard::check($source['shift_id'] === $input->values['expected_shift_id'], 'CASH_MOVEMENT_CREATE_FACTS');
        $snapshot = new CashReservationSnapshot($manifest['cash'], ['site_id' => $source['site_id']]);
        $plan = $this->plans->create($snapshot, $input);
        Guard::check($snapshot->body['cash']['business_period_id'] === $source['business_period_id']
            && Guard::same($manifest['plan'], $plan), 'CASH_MOVEMENT_CREATE_FACTS');
        $this->prefix($source['cash_session_id'], $snapshot->body['cash'], $connection, $lock);
        $this->claims->prove($source, 'create_request_result_id', Results::CREATE, $source['giver_id'], $input->payload(), $connection, $lock, $current);
    }

    /** @param array<string,mixed> $source
     * @return array<string,mixed>
     */
    private function confirmation(array $source, string $connection, bool $lock): array
    {
        $manifest = $source['finalization_manifest'];
        Guard::check(is_array($manifest) && ($manifest['schema'] ?? null) === 1 && is_array($manifest['normalized_payload'] ?? null)
            && is_array($manifest['cash'] ?? null), 'CASH_MOVEMENT_FINAL_MANIFEST');
        $input = ConfirmCashFundMovementData::from($manifest['normalized_payload']);
        $snapshot = new CashReservationSnapshot($manifest['cash'], ['site_id' => $source['site_id']]);
        $plan = $this->plans->confirm($snapshot, $this->before($source), $input);
        Guard::check(Guard::same($manifest['plan'] ?? null, $plan) && $source['actual_amount'] === $input->values['actual_amount']
            && $source['remainder_not_delivered'] === $input->values['remainder_not_delivered']
            && $source['finalization_reason'] === $input->values['reason'] && $source['confirmed_by'] === $source['recipient_id']
            && $source['finalized_by'] === $source['recipient_id'] && $source['confirmed_at'] === $source['finalized_at']
            && $source['cancelled_by'] === null && $source['confirmed_not_delivered'] === null, 'CASH_MOVEMENT_CONFIRMATION');
        Guard::utc($source['confirmed_at']);
        foreach (['cash_balance_before', 'cash_balance_after', 'cash_version_before', 'cash_version_after', 'cash_sequence_before', 'cash_sequence_after'] as $field) {
            Guard::check($source[$field] === $plan[$field], 'CASH_MOVEMENT_CASH_PLAN');
        }
        Guard::check($source['cash_signed_amount'] === $plan['cash_delta'], 'CASH_MOVEMENT_CASH_PLAN');
        $this->prefix($source['cash_session_id'], $snapshot->body['cash'], $connection, $lock);

        return $plan;
    }

    /** @param array<string,mixed> $source
     * @return array<string,mixed>
     */
    private function before(array $source): array
    {
        $before = $source['finalization_manifest']['movement_before'] ?? null;
        Guard::check(is_array($before), 'CASH_MOVEMENT_BEFORE');
        foreach (self::IDENTITY_FIELDS as $field) {
            Guard::check(Guard::same([$before[$field] ?? null], [$source[$field]]), 'CASH_MOVEMENT_BEFORE');
        }
        $this->pending($before);

        return $before;
    }

    /** @param array<string,mixed> $source */
    private function pending(array $source): void
    {
        Guard::check($source['status'] === 'PENDING_CONFIRMATION' && $source['version'] === 1, 'CASH_MOVEMENT_PHASE');
        foreach (self::TERMINAL_FIELDS as $field) {
            Guard::check(array_key_exists($field, $source) && $source[$field] === null, 'CASH_MOVEMENT_PENDING_FACTS');
        }
    }

    /** @param array<string,mixed> $cash */
    private function prefix(string $id, array $cash, string $connection, bool $lock): void
    {
        $prefix = $this->history->prefix($id, $cash['version'], $cash['last_sequence'], $connection, $lock);
        Guard::check($prefix['balance'] === $cash['posted_balance'], 'CASH_MOVEMENT_CASH_PREFIX');
    }

    /** @return list<array<string,mixed>> */
    private function events(string $id, string $connection, bool $lock): array
    {
        return $this->rows->query($this->rows->connection($connection)->table('cash_events')->where(fn ($query) => $query
            ->where('cash_fund_movement_id', $id)->orWhere(fn ($q) => $q->where('source_type', 'CASH_FUND_MOVEMENT')->where('source_id', $id))), $lock);
    }
}
