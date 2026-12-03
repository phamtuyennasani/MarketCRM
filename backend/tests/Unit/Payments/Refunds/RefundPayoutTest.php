<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Refunds;

use App\Modules\Payments\Refunds\Math\CalculateRefundPayout;
use App\Modules\Payments\Refunds\Math\RefundError;
use App\Modules\Payments\Refunds\Math\RefundPayoutData;
use Brick\Math\BigInteger;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class RefundPayoutTest extends TestCase
{
    public static function vectors(): iterable
    {
        $fixture = require dirname(__DIR__, 3).'/Fixtures/Payments/Refunds/fixtures.php';
        foreach (require dirname(__DIR__, 3).'/Fixtures/Payments/Refunds/payout-vectors.php' as $name => [$base, $changes, $commandBase, $commandChanges, $expected]) {
            yield $name => [array_replace_recursive($fixture['payouts'][$base], $changes), array_replace($fixture['commands'][$commandBase], $commandChanges), $expected];
        }
    }

    #[DataProvider('vectors')]
    public function test_literal_payout_oracle_and_conservation(array $input, array $command, array $expected): void
    {
        $before = serialize([$input, $command]);
        try {
            $plan = (new CalculateRefundPayout)->transition(RefundPayoutData::from($input), $command);
        } catch (RefundError $error) {
            $this->assertArrayHasKey('error', $expected);
            $this->assertSame($expected['error'], $error->errorCode);
            $this->assertSame($expected['status'], $error->httpStatus);
            $this->assertSame($before, serialize([$input, $command]));

            return;
        }
        $this->assertArrayNotHasKey('error', $expected);
        foreach ($expected as $field => $value) {
            $this->assertSame($value, $plan[$field], $field);
        }
        $this->assertSame($before, serialize([$input, $command]));
        $this->assertTrue(BigInteger::of($plan['paid_amount_after'])->plus($plan['remaining_amount_after'])->isEqualTo($input['obligation']['approved_amount']));
        $this->assertTrue(BigInteger::of($plan['remaining_amount_after'])->minus($plan['reserved_amount_after'])->isEqualTo($plan['available_amount_after']));
        $this->assertTrue(BigInteger::of($plan['cash_balance_after'])->minus($plan['cash_reserved_amount_after'])->isEqualTo($plan['cash_available_amount_after']));
        $this->assertTrue(BigInteger::of($input['cash']['posted_balance'])->plus($plan['cash_delta'])->isEqualTo($plan['cash_balance_after']));
        $this->assertTrue(BigInteger::of($plan['payout_amount'])->plus($plan['cash_delta'])->isZero());
        foreach (['debt_delta', 'revenue_delta', 'stock_delta'] as $field) {
            $this->assertSame('0', $plan[$field]);
        }
        if ($plan['replay']) {
            $this->assertSame('0', $plan['payout_amount']);
            $this->assertSame($input['obligation']['version'], $plan['obligation_version_after']);
            $this->assertSame($input['cash']['version'], $plan['cash_version_after']);
            $this->assertSame($input['cash']['sequence'], $plan['cash_sequence_after']);
        }
    }

    public static function cashGuards(): iterable
    {
        yield 'withdraw cannot use reserved100 even posted500' => [[], '-400001', 1, 1, ['error' => 'REFUND_CASH_INSUFFICIENT']];
        yield 'withdraw exact free400 preserves pending100' => [[], '-400000', 1, 1, ['balance_after' => '100000', 'available_after' => '0', 'version_after' => 6, 'sequence_after' => '21']];
        yield 'correction projection consumes version not sequence' => [[], '-400000', 1, 0, ['balance_after' => '100000', 'available_after' => '0', 'version_after' => 6, 'sequence_after' => '20']];
        yield 'cash correction cannot consume version reserved for pending' => [['version' => 4294967294], '1', 1, 0, ['error' => 'PAYMENT_LIMIT_EXCEEDED']];
        yield 'event cannot consume sequence reserved for pending' => [['sequence' => '18446744073709551614'], '1', 1, 1, ['error' => 'PAYMENT_LIMIT_EXCEEDED']];
        yield 'zero no-op does not consume reserved headroom' => [['version' => 4294967294, 'sequence' => '18446744073709551614'], '0', 0, 0, ['balance_after' => '500000', 'available_after' => '400000', 'version_after' => 4294967294, 'sequence_after' => '18446744073709551614']];
        yield 'cash deposit cannot overflow money' => [['posted_balance' => '99999999999999999999'], '1', 1, 1, ['error' => 'PAYMENT_LIMIT_EXCEEDED']];
        yield 'delta rejects signed zero' => [[], '-0', 1, 1, ['error' => 'REFUND_DATA_INVALID']];
        yield 'delta cannot omit projection version' => [[], '1', 0, 0, ['error' => 'REFUND_DATA_INVALID']];
    }

    #[DataProvider('cashGuards')]
    public function test_all_other_cash_writers_must_preserve_reservation_and_counter_capacity(array $cashChanges, string $delta, int $versions, int $sequences, array $expected): void
    {
        $fixture = require dirname(__DIR__, 3).'/Fixtures/Payments/Refunds/fixtures.php';
        $input = array_replace_recursive($fixture['payouts']['pending'], ['cash' => $cashChanges]);
        try {
            $actual = (new CalculateRefundPayout)->cashMutationGuard(RefundPayoutData::from($input), $delta, $versions, $sequences);
        } catch (RefundError $error) {
            $this->assertSame($expected['error'] ?? null, $error->errorCode);

            return;
        }
        $this->assertSame($expected, $actual);
    }

    public static function sourceChanges(): iterable
    {
        yield 'debt already cancelled' => [['debt_cancel_amount' => '1', 'paid_amount' => '0', 'reserved_amount' => '0'], false];
        yield 'money actually paid' => [['debt_cancel_amount' => '0', 'paid_amount' => '1', 'reserved_amount' => '0'], false];
        yield 'delivery still pending' => [['debt_cancel_amount' => '0', 'paid_amount' => '0', 'reserved_amount' => '1'], false];
        yield 'necessary guard passes unpaid unreserved but no writer authorized' => [['debt_cancel_amount' => '0', 'paid_amount' => '0', 'reserved_amount' => '0'], true];
    }

    #[DataProvider('sourceChanges')]
    public function test_simple_reversal_never_fabricates_returned_cash(array $facts, bool $allowed): void
    {
        try {
            (new CalculateRefundPayout)->assertSimpleReversalAllowed($facts);
        } catch (RefundError $error) {
            $this->assertFalse($allowed);
            $this->assertSame('REFUND_LINKED_RECONCILIATION_REQUIRED', $error->errorCode);
            $this->assertSame(409, $error->httpStatus);

            return;
        }
        $this->assertTrue($allowed);
    }

    public function test_partial_actual_posted_replay_uses_actual_not_reserved_as_paid(): void
    {
        $fixture = require dirname(__DIR__, 3).'/Fixtures/Payments/Refunds/fixtures.php';
        $state = $fixture['payouts']['posted'];
        $state['obligation']['paid_amount'] = '60000';
        $state['obligation']['remaining_amount'] = '190000';
        $state['cash']['posted_balance'] = '440000';
        $state['cash']['state'] = 'CLOSED';
        $state['cash']['shift_status'] = 'CLOSED';
        $state['intents'][0]['actual_amount'] = '60000';
        $state['intents'][0]['remainder_not_delivered'] = true;
        $state['intents'][0]['remainder_reason'] = 'Đã xác minh 40.000đ chưa giao.';
        $command = array_replace($fixture['commands']['confirm'], ['actual_amount' => '60000', 'remainder_not_delivered' => true, 'remainder_reason' => 'Đã xác minh 40.000đ chưa giao.']);
        $calc = new CalculateRefundPayout;
        $current = $calc->inspect(RefundPayoutData::from($state));
        $this->assertSame('60000', $current['paid_amount']);
        $this->assertSame('190000', $current['available_amount']);
        $this->assertSame('0', $current['reserved_amount']);
        $plan = $calc->transition(RefundPayoutData::from($state), $command);
        $this->assertTrue($plan['replay']);
        $this->assertSame($fixture['id'](80), $plan['payout_id']);
        $this->assertSame('0', $plan['payout_amount']);
        $this->assertSame('0', $plan['cash_delta']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_no_laravel_application_is_booted_by_the_calculators(): void
    {
        $this->assertFalse(class_exists(Application::class, false));
        $this->assertFalse(class_exists(DB::class, false));
    }
}
