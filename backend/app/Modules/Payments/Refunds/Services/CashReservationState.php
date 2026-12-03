<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Modules\Payments\CashClose\Data\CashFundMovementSnapshot;
use App\Modules\Payments\CashClose\Services\CashFundMovementState;
use App\Modules\Payments\CashClose\Services\CashHandoverSourceProof;
use App\Modules\Payments\Corrections\Services\ReceiptCreationState;
use App\Modules\Payments\Refunds\Data\CashReservationSnapshot;
use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Modules\Payments\Refunds\Data\RefundObligationSnapshot;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Modules\Payments\Services\ShiftOpeningClaim;
use App\Support\Commands\CommandContext;
use Brick\Math\BigInteger;

/** Verified pending reservations are independent of immutable cash events and correction history. */
final class CashReservationState
{
    public function __construct(private RefundRows $rows, private RefundObligationState $obligations, private ReceiptCreationState $receipts,
        private CashProjectionHistory $history, private CashFundMovementState $movements, private CashHandoverSourceProof $handovers,
        private ShiftOpeningClaim $openings) {}

    public function read(string $id, string $connection = 'mysql_report', bool $lock = false): CashReservationSnapshot
    {
        return $this->verify($id, $connection, $lock);
    }

    public function beforePostingPayout(string $payoutId, CommandContext $context, string $connection = 'mysql'): CashReservationSnapshot
    {
        $prefix = $this->obligations->beforePostingPayout($payoutId, $context, $connection);
        $payout = $this->rows->row('refund_payouts', $payoutId, $connection, true);

        return $this->verify($payout['cash_session_id'], $connection, true, $prefix);
    }

    public function beforePostingMovement(string $id, CommandContext $context, string $connection = 'mysql'): CashReservationSnapshot
    {
        $prefix = $this->movements->beforePosting($id, $context, $connection);

        return $this->verify($prefix->body['movement']['cash_session_id'], $connection, true, movementPrefix: $prefix);
    }

    private function verify(string $id, string $connection, bool $lock, ?RefundObligationSnapshot $prefix = null,
        ?CashFundMovementSnapshot $movementPrefix = null): CashReservationSnapshot
    {
        $cash = $this->rows->row('cash_sessions', $id, $connection, $lock);
        $shift = $this->rows->row('shifts', $cash['shift_id'], $connection, $lock);
        Guard::check($cash['site_id'] === $shift['site_id'] && $cash['business_period_id'] === $shift['business_period_id']
            && $cash['expected_operating_mode'] === 'STOCK_AND_CASH' && $shift['operating_mode'] === 'STOCK_AND_CASH'
            && $cash['state'] === $shift['status'] && in_array($cash['state'], ['OPEN', 'COUNTING', 'CLOSED'], true), 'REFUND_CASH_SCOPE');
        $pending = $this->rows->read('refund_payout_intents', $connection, ['cash_session_id' => $id, 'status' => 'PENDING_CONFIRMATION'], lock: $lock);
        $ids = RefundLockIds::normalize(['site_id' => $cash['site_id'], 'cash_session_ids' => [$id]]);
        $verified = [];
        $reserved = BigInteger::zero();
        foreach (array_values(array_unique(array_column($pending, 'obligation_id'))) as $obligationId) {
            $snapshot = $prefix !== null && $prefix->current['id'] === $obligationId ? $prefix : $this->obligations->read($obligationId, $connection, $lock);
            $ids = RefundLockIds::merge($ids, $snapshot->lockIds);
            foreach ($snapshot->intents as $intent) {
                if ($intent['cash_session_id'] === $id && $intent['status'] === 'PENDING_CONFIRMATION') {
                    $verified[$intent['id']] = $intent;
                    $reserved = $reserved->plus($intent['amount']);
                }
            }
        }
        Guard::check(count($verified) === count($pending), 'REFUND_CASH_RESERVATION_COMPLETENESS');
        ksort($verified, SORT_STRING);
        $refundReserved = $reserved;
        $pendingMovements = $this->rows->read('cash_fund_movements', $connection, ['cash_session_id' => $id],
            ['status' => ['PENDING_CONFIRMATION', 'POSTING']], $lock);
        $verifiedMovements = [];
        foreach ($pendingMovements as $movement) {
            $state = $movementPrefix !== null && $movementPrefix->body['movement']['id'] === $movement['id'] ? $movementPrefix
                : $this->movements->read($movement['id'], $connection, $lock);
            $row = $state->body['movement'];
            Guard::check($row['status'] === 'PENDING_CONFIRMATION' && $row['site_id'] === $cash['site_id']
                && $row['cash_session_id'] === $id && $row['shift_id'] === $cash['shift_id']
                && $row['business_period_id'] === $cash['business_period_id'], 'CASH_MOVEMENT_RESERVATION_SCOPE');
            $verifiedMovements[$row['id']] = $row;
            $reserved = $reserved->plus(Guard::money($row['amount']));
            $ids = RefundLockIds::merge($ids, $state->lockIds);
        }
        ksort($verifiedMovements, SORT_STRING);
        $pendingCount = count($verified) + count($verifiedMovements);
        $events = $this->rows->read('cash_events', $connection, ['cash_session_id' => $id], lock: $lock);
        usort($events, fn (array $a, array $b): int => BigInteger::of($a['sequence'])->compareTo($b['sequence']));
        $total = BigInteger::zero();
        $provenReceipts = [];
        foreach ($events as $index => $event) {
            Guard::check($event['site_id'] === $cash['site_id'] && $event['shift_id'] === $cash['shift_id']
                && $event['business_period_id'] === $cash['business_period_id'] && $event['sequence'] === (string) ($index + 1), 'REFUND_CASH_LEDGER_SCOPE');
            Guard::utc($event['posted_at']);
            if ($event['event_type'] === 'CUSTOMER_RECEIPT') {
                $receiptId = $event['payment_receipt_id'];
                $this->receipts->read($receiptId, $connection, $lock);
                $ids = RefundLockIds::merge($ids, $this->receipts->lockIds($receiptId, $connection, $lock));
                $provenReceipts[$receiptId] = true;
            } elseif ($event['event_type'] === 'REFUND_PAYOUT') {
                $payout = $this->rows->row('refund_payouts', $event['refund_payout_id'], $connection, $lock);
                $state = $prefix !== null && $prefix->current['id'] === $payout['obligation_id'] ? $prefix
                    : $this->obligations->read($payout['obligation_id'], $connection, $lock);
                Guard::check(in_array($payout['id'], array_column($state->payouts, 'id'), true), 'REFUND_CASH_PAYOUT_ORIGIN');
                $ids = RefundLockIds::merge($ids, $state->lockIds);
            } elseif ($event['event_type'] === 'MID_SHIFT_REMITTANCE') {
                $state = $this->movements->read($event['cash_fund_movement_id'], $connection, $lock);
                Guard::check($state->body['movement']['cash_event_id'] === $event['id'], 'CASH_MOVEMENT_EVENT_ORIGIN');
                $ids = RefundLockIds::merge($ids, $state->lockIds);
            } else {
                $this->funding($event, $cash, $connection, $lock);
            }
            Guard::check(is_string($event['signed_amount']) && preg_match('/\A-?(?:0|[1-9][0-9]{0,19})\z/D', $event['signed_amount']) === 1, 'REFUND_CASH_AMOUNT');
            $total = $total->plus($event['signed_amount']);
        }
        Guard::check($events !== [] && $events[0]['id'] === $cash['opening_event_id'] && $events[0]['event_type'] === 'OPENING', 'REFUND_CASH_OPENING');
        $corrections = $this->rows->read('settlement_corrections', $connection, ['cash_effect_session_id' => $id, 'cash_projection_applied' => true], lock: $lock);
        foreach ($corrections as $correction) {
            Guard::check($correction['status'] === 'POSTED', 'REFUND_CASH_CORRECTION_ORIGIN');
            if (! isset($provenReceipts[$correction['receipt_id']])) {
                $this->receipts->read($correction['receipt_id'], $connection, $lock);
                $ids = RefundLockIds::merge($ids, $this->receipts->lockIds($correction['receipt_id'], $connection, $lock));
                $provenReceipts[$correction['receipt_id']] = true;
            }
            $total = $total->plus($correction['cash_delta']);
        }
        Guard::check($total->isEqualTo(Guard::money($cash['posted_balance'])) && $cash['last_sequence'] === (string) count($events)
            && $cash['version'] === count($events) + count($corrections), 'REFUND_CASH_PROJECTION');
        $prefix = $this->history->prefix($id, $cash['version'], $cash['last_sequence'], $connection, $lock);
        Guard::check($prefix['balance'] === $cash['posted_balance'], 'REFUND_CASH_PROJECTION');
        Guard::check($reserved->isLessThanOrEqualTo($total)
            && BigInteger::of(Guard::version($cash['version']))->plus($pendingCount)->isLessThanOrEqualTo(4294967295)
            && Guard::sequence($cash['last_sequence'])->plus($pendingCount)->isLessThanOrEqualTo('18446744073709551615'), 'REFUND_CASH_RESERVATION_LIMIT');

        return new CashReservationSnapshot(['schema' => 1, 'cash' => [...$cash, 'shift_status' => $shift['status']],
            'intents' => array_values($verified), 'movements' => array_values($verifiedMovements),
            'refund_reserved_amount' => (string) $refundReserved, 'movement_reserved_amount' => (string) $reserved->minus($refundReserved),
            'reserved_amount' => (string) $reserved, 'available_amount' => (string) $total->minus($reserved),
            'pending_count' => $pendingCount], $ids);
    }

    /** @param array<string,mixed> $event
     * @param  array<string,mixed>  $cash
     */
    private function funding(array $event, array $cash, string $connection, bool $lock): void
    {
        Guard::check(in_array($event['event_type'], ['OPENING', 'FUNDING'], true) && $event['payment_receipt_id'] === null
            && $event['refund_payout_id'] === null && $event['cash_fund_movement_id'] === null, 'REFUND_CASH_EVENT_UNSUPPORTED');
        $uses = $this->rows->read('cash_source_uses', $connection, ['cash_event_id' => $event['id']], lock: $lock);
        Guard::check($uses !== [], 'REFUND_CASH_SOURCE_USE');
        $sum = BigInteger::zero();
        foreach ($uses as $use) {
            $source = $this->rows->row('cash_sources', $use['cash_source_id'], $connection, $lock);
            $request = $this->rows->row('request_results', $source['request_result_id'], $connection, $lock);
            Guard::check($use['status'] === 'POSTED' && $use['purpose'] === $event['event_type'] && $use['cash_session_id'] === $cash['id']
                && $use['site_id'] === $cash['site_id'] && $use['shift_id'] === $cash['shift_id'] && $use['business_period_id'] === $cash['business_period_id']
                && $use['actor_id'] === $event['actor_id'] && $source['status'] === 'CONFIRMED' && $source['version'] === 1
                && $source['site_id'] === $cash['site_id'] && $source['confirmed_amount'] === $use['amount'] && $source['confirmed_by'] === $source['receiver_id']
                && $request['posted_at'] !== null && $request['actor_user_id'] === $source['confirmed_by'] && $request['site_id'] === $cash['site_id'], 'REFUND_CASH_FUNDING_ORIGIN');
            if ($source['source_kind'] === 'HANDOVER_RECEIPT') {
                $receipt = $this->handovers->fundingReceipt($source['handover_receipt_id'], $cash['site_id'], $cash['id'], $connection, $lock, [$cash['id']]);
                Guard::check($source['handover_destination_type'] === 'NEXT_SHIFT' && $receipt['cash_source_id'] === $source['id']
                    && $receipt['accepted_amount'] === $source['confirmed_amount'] && $receipt['receiver_id'] === $source['receiver_id']
                    && $receipt['giver_id'] === $source['giver_id'] && $receipt['confirmed_by'] === $source['confirmed_by']
                    && $receipt['confirmed_at'] === $source['confirmed_at'] && $receipt['request_result_id'] === $source['request_result_id']
                    && $source['receiver_id'] === $use['actor_id'] && $request['result_reference'] === $receipt['id'], 'CASH_HANDOVER_SOURCE_ORIGIN');
            } else {
                Guard::check(in_array($source['source_kind'], ['ZERO_OPENING_COUNT', 'MANAGER_FUNDING_RECEIPT'], true)
                    && $source['handover_receipt_id'] === null && $source['handover_destination_type'] === null
                    && $request['operation'] === ($source['source_kind'] === 'ZERO_OPENING_COUNT' ? 'shifts.open' : 'cash.sources.confirm')
                    && $request['result_reference'] === ($source['source_kind'] === 'ZERO_OPENING_COUNT' ? $cash['shift_id'] : $source['id']), 'REFUND_CASH_FUNDING_ORIGIN');
            }
            $sum = $sum->plus(Guard::money($use['amount']));
        }
        Guard::check($sum->isEqualTo($event['signed_amount']), 'REFUND_CASH_SOURCE_AMOUNT');
        if ($event['event_type'] === 'OPENING') {
            Guard::check($event['source_type'] === 'CASH_SESSION' && $event['source_id'] === $cash['id'] && $event['cash_source_use_id'] === null
                && $event['id'] === $cash['opening_event_id'] && $sum->isEqualTo($cash['opening_amount']), 'REFUND_CASH_OPENING');
            $claims = $this->rows->read('request_results', $connection, ['operation' => 'shifts.open', 'site_id' => $cash['site_id'],
                'actor_user_id' => $cash['opened_by'], 'result_reference' => $cash['shift_id']], lock: $lock);
            Guard::check(count($claims) === 1, 'REFUND_CASH_OPENING_CLAIM');
            $this->openings->verifyCommitted($claims[0], $this->rows->row('shifts', $cash['shift_id'], $connection, $lock), $cash,
                $this->history->prefix($cash['id'], 1, '1', $connection, $lock), $cash['opening_amount'] === '0' ? [] : array_column($uses, 'cash_source_id'));
        } else {
            Guard::check(count($uses) === 1 && $event['source_type'] === 'CASH_SOURCE_USE' && $event['source_id'] === $uses[0]['id']
                && $event['cash_source_use_id'] === $uses[0]['id'] && $sum->isPositive(), 'REFUND_CASH_FUNDING_ORIGIN');
        }
    }
}
