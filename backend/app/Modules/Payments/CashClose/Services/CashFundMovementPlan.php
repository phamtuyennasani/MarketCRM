<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Modules\Payments\CashClose\Data\CancelCashFundMovementData;
use App\Modules\Payments\CashClose\Data\ConfirmCashFundMovementData;
use App\Modules\Payments\CashClose\Data\CreateCashFundMovementData;
use App\Modules\Payments\Refunds\Data\CashReservationSnapshot;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;

/** Exact union arithmetic. Trusted snapshots originate from source readers, never HTTP balances. */
final class CashFundMovementPlan
{
    /** @return array<string,mixed> */
    public function create(CashReservationSnapshot $snapshot, CreateCashFundMovementData $input): array
    {
        $body = $snapshot->body;
        $cash = $body['cash'];
        $this->open($cash);
        if ($cash['id'] !== $input->values['cash_session_id'] || $cash['site_id'] !== $input->values['site_id']
            || $cash['shift_id'] !== $input->values['expected_shift_id'] || $cash['version'] !== $input->values['expected_cash_version']) {
            throw new DomainError('CASH_MOVEMENT_CONTEXT_CHANGED', 'Phiên quỹ đã đổi. Giữ nội dung và xem trước lại.', 409);
        }
        $reserved = Guard::money($body['reserved_amount'])->plus(Guard::money($input->values['amount']));
        if ($reserved->isGreaterThan(Guard::money($cash['posted_balance']))) {
            throw new DomainError('CASH_OUTGOING_INSUFFICIENT', 'Tiền còn có thể giao không đủ sau các khoản đã dành.', 409);
        }
        $pending = $this->pending($body) + 1;
        $this->capacity($cash['version'], $cash['last_sequence'], $pending);

        return ['status' => 'PENDING_CONFIRMATION', 'version' => 1, 'cash_delta' => '0', 'reserved_amount_after' => (string) $reserved,
            'pending_count_after' => $pending, 'cash_balance_before' => $cash['posted_balance'], 'cash_balance_after' => $cash['posted_balance'],
            'cash_version_before' => $cash['version'], 'cash_version_after' => $cash['version'],
            'cash_sequence_before' => $cash['last_sequence'], 'cash_sequence_after' => $cash['last_sequence']];
    }

    /** @param array<string,mixed> $movement
     * @return array<string,mixed>
     */
    public function confirm(CashReservationSnapshot $snapshot, array $movement, ConfirmCashFundMovementData $input): array
    {
        $body = $snapshot->body;
        $cash = $body['cash'];
        $this->open($cash);
        $this->current($movement, $input->values['movement_id'], $input->values['expected_version']);
        Guard::check($cash['id'] === $movement['cash_session_id'] && $cash['site_id'] === $movement['site_id']
            && $cash['shift_id'] === $movement['shift_id'] && $cash['shift_id'] === $input->values['expected_shift_id'], 'CASH_MOVEMENT_SCOPE');
        $actual = Guard::money($input->values['actual_amount']);
        $amount = Guard::money($movement['amount']);
        if ($actual->isZero() || $actual->isGreaterThan($amount)
            || $input->values['remainder_not_delivered'] !== $actual->isLessThan($amount)) {
            throw new DomainError('CASH_MOVEMENT_ACTUAL_INVALID', 'Số thực nhận phải trong khoản đã dành; nhận thiếu cần xác nhận phần dư chưa giao.', 422);
        }
        $matches = array_values(array_filter($body['movements'], fn (array $row): bool => $row['id'] === $movement['id']));
        Guard::check(count($matches) === 1 && Guard::same($matches[0], $movement), 'CASH_MOVEMENT_RESERVATION');
        $reserved = Guard::money($body['reserved_amount'])->minus($amount);
        $balance = Guard::money($cash['posted_balance'])->minus($actual);
        $pending = $this->pending($body) - 1;
        Guard::check(! $reserved->isNegative() && ! $balance->isNegative() && $reserved->isLessThanOrEqualTo($balance)
            && $pending >= 0, 'CASH_MOVEMENT_RESERVATION');
        $version = Guard::version($cash['version']) + 1;
        $sequence = (string) Guard::sequence($cash['last_sequence'])->plus(1);
        $this->capacity($version, $sequence, $pending);

        return ['status' => 'POSTED', 'version' => 2, 'cash_delta' => '-'.$input->values['actual_amount'],
            'reserved_amount_after' => (string) $reserved, 'pending_count_after' => $pending,
            'cash_balance_before' => $cash['posted_balance'], 'cash_balance_after' => (string) $balance,
            'cash_version_before' => $cash['version'], 'cash_version_after' => $version,
            'cash_sequence_before' => $cash['last_sequence'], 'cash_sequence_after' => $sequence];
    }

    /** @param array<string,mixed> $movement
     * @return array<string,mixed>
     */
    public function cancel(array $movement, CancelCashFundMovementData $input): array
    {
        $this->current($movement, $input->values['movement_id'], $input->values['expected_version']);

        return ['status' => 'CANCELLED', 'version' => 2, 'cash_delta' => '0', 'released_amount' => $movement['amount']];
    }

    /** @param array<string,mixed> $cash */
    private function open(array $cash): void
    {
        if ($cash['state'] !== 'OPEN' || $cash['shift_status'] !== 'OPEN') {
            throw new DomainError('CASH_SESSION_NOT_OPEN', 'Phiên quỹ không còn mở để giao tiền.', 409);
        }
    }

    /** @param array<string,mixed> $movement */
    private function current(array $movement, string $id, int $version): void
    {
        if ($movement['id'] !== $id || $movement['status'] !== 'PENDING_CONFIRMATION' || $movement['version'] !== 1 || $version !== 1) {
            throw new DomainError('CASH_MOVEMENT_CHANGED', 'Khoản giao tiền đã thay đổi hoặc đã kết thúc. Kiểm tra kết quả trước khi giao tiếp.', 409);
        }
    }

    /** @param array<string,mixed> $body */
    private function pending(array $body): int
    {
        Guard::check(is_int($body['pending_count']) && $body['pending_count'] >= 0, 'CASH_MOVEMENT_PENDING_COUNT');

        return $body['pending_count'];
    }

    private function capacity(int $version, string $sequence, int $pending): void
    {
        if (BigInteger::of($version)->plus($pending)->isGreaterThan(4294967295)
            || Guard::sequence($sequence)->plus($pending)->isGreaterThan('18446744073709551615')) {
            throw new DomainError('CASH_SEQUENCE_LIMIT', 'Phiên quỹ không còn đủ thứ tự ghi sổ cho các khoản đang chờ.', 422);
        }
    }
}
