<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Math;

/** Complete trusted obligation-or-cash intent union. Completeness needs a separate source reader. */
final readonly class RefundPayoutData
{
    /** @param array<string,mixed> $facts */
    private function __construct(public array $facts) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $n = RefundNumbers::class;
        $input += ['other_cash_reservations' => []];
        $n::shape($input, ['obligation', 'cash', 'intents', 'other_cash_reservations'], 'input');
        $obligation = $n::shape($input['obligation'], ['id', 'site_id', 'sale_id', 'source_id', 'beneficiary_kind', 'beneficiary_key', 'approved_amount', 'paid_amount', 'remaining_amount', 'reserved_amount', 'status', 'version'], 'obligation');
        foreach (['id', 'site_id', 'source_id'] as $field) {
            $n::id($obligation[$field], 'obligation.'.$field);
        }
        if ($obligation['sale_id'] !== null) {
            $n::id($obligation['sale_id'], 'obligation.sale_id');
        }
        self::beneficiary($obligation, 'obligation');
        foreach (['approved_amount', 'paid_amount', 'remaining_amount', 'reserved_amount'] as $field) {
            $n::money($obligation[$field], 'obligation.'.$field);
        }
        $n::enum($obligation['status'], ['PENDING_REVIEW', 'APPROVED_PENDING_PAYOUT', 'PARTIALLY_PAID', 'SETTLED'], 'obligation.status');
        $n::version($obligation['version'], 'obligation.version');
        $cash = $n::shape($input['cash'], ['id', 'site_id', 'state', 'shift_status', 'posted_balance', 'version', 'sequence'], 'cash');
        $n::id($cash['id'], 'cash.id');
        $n::id($cash['site_id'], 'cash.site_id');
        $n::enum($cash['state'], ['OPEN', 'COUNTING', 'CLOSED'], 'cash.state');
        $n::enum($cash['shift_status'], ['OPEN', 'COUNTING', 'CLOSED'], 'cash.shift_status');
        $n::money($cash['posted_balance'], 'cash.posted_balance');
        $n::version($cash['version'], 'cash.version');
        $n::sequence($cash['sequence'], 'cash.sequence');
        if (! is_array($input['intents']) || ! array_is_list($input['intents'])) {
            throw new RefundError('REFUND_DATA_INVALID', 422, 'intents');
        }
        foreach ($input['intents'] as $index => $intent) {
            $field = 'intents.'.$index;
            $n::shape($intent, ['id', 'obligation_id', 'cash_session_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'reserved_amount', 'status', 'version', 'payout_id', 'actual_amount', 'not_delivered', 'cancellation_reason', 'remainder_not_delivered', 'remainder_reason'], $field);
            foreach (['id', 'obligation_id', 'cash_session_id', 'site_id'] as $key) {
                $n::id($intent[$key], $field.'.'.$key);
            }
            self::beneficiary($intent, $field);
            $n::money($intent['reserved_amount'], $field.'.reserved_amount');
            $n::enum($intent['status'], ['PENDING_CONFIRMATION', 'POSTED', 'CANCELLED'], $field.'.status');
            $n::version($intent['version'], $field.'.version');
            if ($intent['payout_id'] !== null) {
                $n::id($intent['payout_id'], $field.'.payout_id');
            }
            if ($intent['actual_amount'] !== null) {
                $n::money($intent['actual_amount'], $field.'.actual_amount');
            }
            if (! is_bool($intent['not_delivered']) || ! is_bool($intent['remainder_not_delivered'])) {
                throw new RefundError('REFUND_DATA_INVALID', 422, $field.'.not_delivered');
            }
            if ($intent['remainder_reason'] !== null) {
                $n::text($intent['remainder_reason'], $field.'.remainder_reason');
            }
            if ($intent['cancellation_reason'] !== null) {
                $n::text($intent['cancellation_reason'], $field.'.cancellation_reason');
            }
        }
        if (! is_array($input['other_cash_reservations']) || ! array_is_list($input['other_cash_reservations'])) {
            throw new RefundError('REFUND_DATA_INVALID', 422, 'other_cash_reservations');
        }
        foreach ($input['other_cash_reservations'] as $index => $reservation) {
            $field = 'other_cash_reservations.'.$index;
            $n::shape($reservation, ['kind', 'id', 'site_id', 'cash_session_id', 'reserved_amount'], $field);
            $n::enum($reservation['kind'], ['CASH_FUND_MOVEMENT'], $field.'.kind');
            foreach (['id', 'site_id', 'cash_session_id'] as $key) {
                $n::id($reservation[$key], $field.'.'.$key);
            }
            $n::money($reservation['reserved_amount'], $field.'.reserved_amount');
        }

        return new self($input);
    }

    /** @param array<string,mixed> $row */
    public static function beneficiary(array $row, string $field): void
    {
        RefundNumbers::enum($row['beneficiary_kind'], ['CUSTOMER', 'REFERENCE'], $field.'.beneficiary_kind');
        if ($row['beneficiary_kind'] === 'CUSTOMER') {
            RefundNumbers::id($row['beneficiary_key'], $field.'.beneficiary_key');
        } else {
            RefundNumbers::text($row['beneficiary_key'], $field.'.beneficiary_key');
        }
    }
}
