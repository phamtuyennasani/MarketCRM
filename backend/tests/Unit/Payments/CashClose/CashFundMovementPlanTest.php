<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\CashClose;

use App\Modules\Payments\CashClose\Data\CancelCashFundMovementData;
use App\Modules\Payments\CashClose\Data\ConfirmCashFundMovementData;
use App\Modules\Payments\CashClose\Data\CreateCashFundMovementData;
use App\Modules\Payments\CashClose\Services\CashFundMovementPlan;
use App\Modules\Payments\Refunds\Data\CashReservationSnapshot;
use App\Modules\Payments\Refunds\Math\CalculateRefundPayout;
use App\Modules\Payments\Refunds\Math\RefundError;
use App\Modules\Payments\Refunds\Math\RefundPayoutData;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CashFundMovementPlanTest extends TestCase
{
    private static function id(int $number): string
    {
        return '00000000-0000-4000-8000-'.str_pad((string) $number, 12, '0', STR_PAD_LEFT);
    }

    /** @return array<string,mixed> */
    private function body(): array
    {
        return ['cash' => ['id' => self::id(1), 'site_id' => self::id(2), 'shift_id' => self::id(3), 'state' => 'OPEN',
            'shift_status' => 'OPEN', 'version' => 5, 'last_sequence' => '4', 'posted_balance' => '500000'],
            'reserved_amount' => '200000', 'pending_count' => 2, 'intents' => [], 'movements' => []];
    }

    /** @return array<string,mixed> */
    private function createInput(string $amount): array
    {
        return ['schema' => 1, 'site_id' => self::id(2), 'cash_session_id' => self::id(1), 'expected_shift_id' => self::id(3),
            'expected_cash_version' => 5, 'recipient_id' => self::id(4), 'amount' => $amount, 'reason' => 'Nộp tiền đã kiểm đếm.'];
    }

    public static function createCases(): iterable
    {
        yield 'exact available respects both reservations' => [[], '300000', ['reserved_amount_after' => '500000', 'cash_delta' => '0', 'cash_version_after' => 5, 'cash_sequence_after' => '4']];
        yield 'one above union available' => [[], '300001', ['error' => 'CASH_OUTGOING_INSUFFICIENT']];
        yield 'version capacity belongs to all pending' => [['version' => 4294967293], '1', ['error' => 'CASH_SEQUENCE_LIMIT']];
        yield 'sequence capacity belongs to all pending' => [['last_sequence' => '18446744073709551613'], '1', ['error' => 'CASH_SEQUENCE_LIMIT']];
        yield 'counting rejects physical delivery' => [['state' => 'COUNTING', 'shift_status' => 'COUNTING'], '1', ['error' => 'CASH_SESSION_NOT_OPEN']];
        yield 'last reserved terminal capacity is usable' => [['version' => 4294967292, 'last_sequence' => '18446744073709551612'], '1', ['pending_count_after' => 3, 'cash_version_after' => 4294967292]];
    }

    #[DataProvider('createCases')]
    public function test_create_preserves_union_and_counter_capacity(array $cashChanges, string $amount, array $expected): void
    {
        $body = $this->body();
        $body['cash'] = array_replace($body['cash'], $cashChanges);
        $input = $this->createInput($amount);
        $input['expected_cash_version'] = $body['cash']['version'];
        try {
            $plan = (new CashFundMovementPlan)->create(new CashReservationSnapshot($body, ['site_id' => self::id(2)]), CreateCashFundMovementData::from($input));
        } catch (DomainError $error) {
            $this->assertSame($expected['error'] ?? null, $error->errorCode);

            return;
        }
        $this->assertArrayNotHasKey('error', $expected);
        foreach ($expected as $key => $value) {
            $this->assertSame($value, $plan[$key]);
        }
    }

    public static function confirmCases(): iterable
    {
        yield 'full receipt consumes only actual' => ['100000', false, ['cash_balance_after' => '400000', 'reserved_amount_after' => '100000', 'cash_delta' => '-100000']];
        yield 'partial actual releases whole pending reservation' => ['60000', true, ['cash_balance_after' => '440000', 'reserved_amount_after' => '100000', 'cash_delta' => '-60000']];
        yield 'partial needs verified undelivered remainder' => ['60000', false, ['error' => 'CASH_MOVEMENT_ACTUAL_INVALID']];
        yield 'full cannot assert an undelivered remainder' => ['100000', true, ['error' => 'CASH_MOVEMENT_ACTUAL_INVALID']];
        yield 'actual above pending' => ['100001', false, ['error' => 'CASH_MOVEMENT_ACTUAL_INVALID']];
    }

    #[DataProvider('confirmCases')]
    public function test_confirmation_debits_actual_and_releases_only_its_reservation(string $actual, bool $partial, array $expected): void
    {
        $body = $this->body();
        $movement = ['id' => self::id(5), 'site_id' => self::id(2), 'cash_session_id' => self::id(1), 'shift_id' => self::id(3),
            'status' => 'PENDING_CONFIRMATION', 'version' => 1, 'amount' => '100000'];
        $body['movements'] = [$movement];
        $input = ConfirmCashFundMovementData::from(['schema' => 1, 'movement_id' => self::id(5), 'expected_version' => 1,
            'expected_shift_id' => self::id(3), 'actual_amount' => $actual, 'remainder_not_delivered' => $partial, 'reason' => 'Đã kiểm đếm tiền thực nhận và phần chưa giao.']);
        try {
            $plan = (new CashFundMovementPlan)->confirm(new CashReservationSnapshot($body, ['site_id' => self::id(2)]), $movement, $input);
        } catch (DomainError $error) {
            $this->assertSame($expected['error'] ?? null, $error->errorCode);

            return;
        }
        $this->assertArrayNotHasKey('error', $expected);
        foreach ($expected as $key => $value) {
            $this->assertSame($value, $plan[$key]);
        }
        $this->assertSame(6, $plan['cash_version_after']);
        $this->assertSame('5', $plan['cash_sequence_after']);
        $this->assertSame(1, $plan['pending_count_after']);
    }

    public function test_cancel_releases_no_cash_and_terminal_retry_cannot_release_twice(): void
    {
        $movement = ['id' => self::id(5), 'status' => 'PENDING_CONFIRMATION', 'version' => 1, 'amount' => '100000'];
        $input = CancelCashFundMovementData::from(['schema' => 1, 'movement_id' => self::id(5), 'expected_version' => 1,
            'confirmed_not_delivered' => true, 'reason' => 'Đã xác minh toàn bộ khoản này chưa giao.']);
        $plan = (new CashFundMovementPlan)->cancel($movement, $input);
        $this->assertSame(['status' => 'CANCELLED', 'version' => 2, 'cash_delta' => '0', 'released_amount' => '100000'], $plan);
        $this->expectException(DomainError::class);
        (new CashFundMovementPlan)->cancel(array_replace($movement, ['status' => 'CANCELLED', 'version' => 2]), $input);
    }

    public function test_refund_math_cannot_spend_pending_remittance_or_its_terminal_capacity(): void
    {
        $fixture = require dirname(__DIR__, 3).'/Fixtures/Payments/Refunds/fixtures.php';
        $state = $fixture['payouts']['empty'];
        $state['other_cash_reservations'] = [['kind' => 'CASH_FUND_MOVEMENT', 'id' => self::id(99),
            'site_id' => $state['cash']['site_id'], 'cash_session_id' => $state['cash']['id'], 'reserved_amount' => '450000']];
        $calculator = new CalculateRefundPayout;
        $view = $calculator->inspect(RefundPayoutData::from($state));
        $this->assertSame('450000', $view['cash_reserved_amount']);
        $this->assertSame('50000', $view['cash_available_amount']);
        try {
            $calculator->transition(RefundPayoutData::from($state), $fixture['commands']['create']);
            $this->fail('Refund would spend money reserved for physical remittance.');
        } catch (RefundError $error) {
            $this->assertSame('REFUND_CASH_INSUFFICIENT', $error->errorCode);
        }
        $state['cash']['version'] = 4294967294;
        $this->expectException(RefundError::class);
        $calculator->cashMutationGuard(RefundPayoutData::from($state), '1', 1, 0);
    }
}
