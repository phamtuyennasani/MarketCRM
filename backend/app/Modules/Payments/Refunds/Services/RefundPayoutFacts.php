<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Modules\Payments\Refunds\Data\CashReservationSnapshot;
use App\Modules\Payments\Refunds\Data\RefundObligationSnapshot;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;

/** Adapter from separately verified source/current snapshots to trusted pure-math facts. */
final class RefundPayoutFacts
{
    /** @return array<string,mixed> */
    public function make(RefundObligationSnapshot $obligation, CashReservationSnapshot $cash): array
    {
        $creation = $obligation->creation;
        $current = $obligation->current;
        $cashRow = $cash->body['cash'] ?? null;
        Guard::check(is_array($cashRow) && ($creation['id'] ?? null) === ($current['id'] ?? null)
            && ($creation['site_id'] ?? null) === ($cashRow['site_id'] ?? null), 'REFUND_FACT_SCOPE');
        $this->fields($creation, ['id', 'site_id', 'sale_id', 'source_id', 'beneficiary_kind', 'beneficiary_key', 'approved_amount']);
        $this->fields($current, ['id', 'paid_amount', 'remaining_amount', 'reserved_amount', 'status', 'version']);
        $this->fields($cashRow, ['id', 'site_id', 'state', 'shift_status', 'posted_balance', 'version', 'last_sequence']);
        $union = Guard::indexed($obligation->intents);
        $cashIntents = $cash->body['intents'] ?? null;
        Guard::check(is_array($cashIntents) && array_is_list($cashIntents), 'REFUND_FACT_CASH_INTENTS');
        foreach ($cashIntents as $intent) {
            Guard::check(is_array($intent) && Guard::uuid($intent['id'] ?? null)
                && ($intent['status'] ?? null) === 'PENDING_CONFIRMATION' && ($intent['cash_session_id'] ?? null) === $cashRow['id'], 'REFUND_FACT_CASH_INTENTS');
            if (isset($union[$intent['id']])) {
                Guard::check(Guard::same($union[$intent['id']], $intent), 'REFUND_FACT_INTENT_CHANGED');
            } else {
                $union[$intent['id']] = $intent;
            }
        }
        ksort($union, SORT_STRING);
        $payouts = Guard::indexed($obligation->payouts);
        $intents = [];
        foreach ($union as $intent) {
            $this->fields($intent, ['id', 'obligation_id', 'cash_session_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'amount',
                'status', 'version', 'payout_id', 'confirmed_not_delivered', 'finalization_reason']);
            $payout = null;
            if ($intent['status'] === 'POSTED') {
                $payout = $payouts[$intent['payout_id'] ?? ''] ?? null;
                Guard::check($payout !== null && ($payout['payout_intent_id'] ?? null) === $intent['id'], 'REFUND_FACT_PAYOUT');
                $this->fields($payout, ['amount', 'remainder_not_delivered', 'remainder_reason']);
            }
            $intents[] = ['id' => $intent['id'], 'obligation_id' => $intent['obligation_id'], 'cash_session_id' => $intent['cash_session_id'],
                'site_id' => $intent['site_id'], 'beneficiary_kind' => $intent['beneficiary_kind'], 'beneficiary_key' => $intent['beneficiary_key'],
                'reserved_amount' => $intent['amount'], 'status' => $intent['status'], 'version' => $intent['version'], 'payout_id' => $intent['payout_id'],
                'actual_amount' => $payout['amount'] ?? null, 'not_delivered' => $intent['status'] === 'CANCELLED' && $intent['confirmed_not_delivered'] === true,
                'cancellation_reason' => $intent['status'] === 'CANCELLED' ? $intent['finalization_reason'] : null,
                'remainder_not_delivered' => $payout['remainder_not_delivered'] ?? false, 'remainder_reason' => $payout['remainder_reason'] ?? null];
        }

        $otherReservations = [];
        $movements = $cash->body['movements'] ?? [];
        Guard::check(is_array($movements) && array_is_list($movements), 'REFUND_FACT_CASH_MOVEMENTS');
        foreach ($movements as $movement) {
            Guard::check(is_array($movement) && Guard::uuid($movement['id'] ?? null)
                && ($movement['status'] ?? null) === 'PENDING_CONFIRMATION' && ($movement['site_id'] ?? null) === $cashRow['site_id']
                && ($movement['cash_session_id'] ?? null) === $cashRow['id'], 'REFUND_FACT_CASH_MOVEMENTS');
            $otherReservations[] = ['kind' => 'CASH_FUND_MOVEMENT', 'id' => $movement['id'], 'site_id' => $movement['site_id'],
                'cash_session_id' => $movement['cash_session_id'], 'reserved_amount' => $movement['amount']];
        }

        return ['obligation' => ['id' => $creation['id'], 'site_id' => $creation['site_id'], 'sale_id' => $creation['sale_id'],
            'source_id' => $creation['source_id'], 'beneficiary_kind' => $creation['beneficiary_kind'], 'beneficiary_key' => $creation['beneficiary_key'],
            'approved_amount' => $creation['approved_amount'], 'paid_amount' => $current['paid_amount'], 'remaining_amount' => $current['remaining_amount'],
            'reserved_amount' => $current['reserved_amount'], 'status' => $current['status'], 'version' => $current['version']],
            'cash' => ['id' => $cashRow['id'], 'site_id' => $cashRow['site_id'], 'state' => $cashRow['state'], 'shift_status' => $cashRow['shift_status'],
                'posted_balance' => $cashRow['posted_balance'], 'version' => $cashRow['version'], 'sequence' => $cashRow['last_sequence']],
            'intents' => $intents, 'other_cash_reservations' => $otherReservations];
    }

    /** @param array<string,mixed> $row
     * @param  list<string>  $fields
     */
    private function fields(array $row, array $fields): void
    {
        Guard::check(array_diff($fields, array_keys($row)) === [], 'REFUND_FACT_FIELDS');
    }
}
