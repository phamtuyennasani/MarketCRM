<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Refunds;

use App\Modules\Payments\Refunds\Math\CalculateReturnResolution;
use App\Modules\Payments\Refunds\Math\RefundError;
use App\Modules\Payments\Refunds\Math\ReturnResolutionData;
use App\Modules\Sales\Services\AllocateReturnAmount;
use Brick\Math\BigInteger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReturnResolutionTest extends TestCase
{
    public static function vectors(): iterable
    {
        $fixture = require dirname(__DIR__, 3).'/Fixtures/Payments/Refunds/fixtures.php';
        foreach (require dirname(__DIR__, 3).'/Fixtures/Payments/Refunds/resolution-vectors.php' as $name => [$base, $changes, $expected]) {
            yield $name => [array_replace_recursive($fixture['resolutions'][$base], $changes), $expected];
        }
    }

    #[DataProvider('vectors')]
    public function test_literal_resolution_oracle(array $input, array $expected): void
    {
        $before = serialize($input);
        try {
            $plan = (new CalculateReturnResolution)->calculate(ReturnResolutionData::from($input));
        } catch (RefundError $error) {
            $this->assertArrayHasKey('error', $expected);
            $this->assertSame($expected['error'], $error->errorCode);
            $this->assertSame($expected['status'], $error->httpStatus);
            $this->assertSame($before, serialize($input));

            return;
        }
        $this->assertArrayNotHasKey('error', $expected);
        foreach ($expected as $field => $value) {
            $this->assertSame($value, $plan[$field], $field);
        }
        $this->assertSame($before, serialize($input));
        $this->assertTrue(BigInteger::of($plan['refund_amount'])->plus($plan['debt_cancel_amount'])->isEqualTo($input['source']['value']));
        $this->assertSame($input['confirmation']['confirmed_paid_amount'], $plan['refund_amount']);
        $this->assertSame($input['confirmation']['confirmed_unpaid_amount'], $plan['debt_cancel_amount']);
        $this->assertSame('0', $plan['cash_delta']);
        $this->assertSame('0', $plan['revenue_delta']);
        $this->assertSame('0', $plan['stock_delta']);
        $this->assertSame($plan['refund_amount'] !== '0', $plan['create_obligation']);
        $this->assertSame($plan['debt_cancel_amount'] !== '0', $plan['create_debt_entry']);
        if ($input['account'] !== null) {
            $this->assertTrue(BigInteger::of($plan['account_balance_after'])->plus($plan['debt_cancel_amount'])->isEqualTo($input['account']['balance']));
            $this->assertFalse(BigInteger::of($plan['account_balance_after'])->isNegative());
        }
        $this->assertTrue(BigInteger::of($plan['sale_remaining_after'])->plus($input['source']['value'])->plus($input['sale']['prior_refund_amount'])->plus($input['sale']['prior_debt_cancel_amount'])->isEqualTo($input['sale']['value']));
    }

    public static function invalidMoney(): iterable
    {
        foreach (['negative' => '-1', 'native integer' => 1, 'float' => 1.0, 'scientific' => '1e3', 'decimal' => '1.0', 'plus' => '+1', 'leading zero' => '01', 'leading space' => ' 1', 'trailing space' => '1 ', 'overflow' => '100000000000000000000', 'empty' => '', 'null' => null, 'boolean' => true, 'array' => ['1']] as $name => $value) {
            yield $name => [$value];
        }
    }

    #[DataProvider('invalidMoney')]
    public function test_no_money_coercion(mixed $invalid): void
    {
        $fixture = require dirname(__DIR__, 3).'/Fixtures/Payments/Refunds/fixtures.php';
        $input = $fixture['resolutions']['resolution'];
        $input['confirmation']['refund_amount'] = $invalid;
        try {
            ReturnResolutionData::from($input);
            $this->fail('Canonical integer strings are required.');
        } catch (RefundError $error) {
            $this->assertSame('REFUND_DATA_INVALID', $error->errorCode);
        }
    }

    public function test_unknown_fields_and_missing_fields_are_rejected(): void
    {
        $fixture = require dirname(__DIR__, 3).'/Fixtures/Payments/Refunds/fixtures.php';
        foreach ([['override_account_debt' => '900000'], ['free_refund' => true]] as $extra) {
            try {
                ReturnResolutionData::from([...$fixture['resolutions']['resolution'], ...$extra]);
                $this->fail('No public bypass field.');
            } catch (RefundError $error) {
                $this->assertSame('REFUND_DATA_INVALID', $error->errorCode);
            }
        }
        $input = $fixture['resolutions']['resolution'];
        unset($input['confirmation']['confirmed_unpaid_amount']);
        $this->expectException(RefundError::class);
        ReturnResolutionData::from($input);
    }

    public function test_existing_rounding_allocator_is_reused_without_duplicate_finance_rounding(): void
    {
        $allocator = new AllocateReturnAmount;
        $this->assertSame('0', $allocator->cumulative('3.000', '1', '1.000'));
        $this->assertSame('1', $allocator->cumulative('3.000', '1', '2.000'));
        $this->assertSame('1', $allocator->cumulative('3.000', '1', '3.000'));
        $this->assertSame('1', $allocator->cumulative('2.000', '1', '1.000'));
        $this->assertSame('100001', $allocator->cumulative('3.000', '300002', '1.000'));
        $this->assertSame('200001', $allocator->cumulative('3.000', '300002', '2.000'));
        $this->assertSame('300002', $allocator->cumulative('3.000', '300002', '3.000'));
    }

    public function test_legacy_paid_refund_does_not_require_an_invented_opening_debt(): void
    {
        $fixture = require dirname(__DIR__, 3).'/Fixtures/Payments/Refunds/fixtures.php';
        $input = $fixture['resolutions']['paid'];
        $input['payment'] = ['mode' => 'LEGACY_PAID_EVIDENCE', 'evidence_note' => 'Đã đối chiếu chứng từ thanh toán đầy đủ của chính đơn cũ.'];
        $plan = (new CalculateReturnResolution)->calculate(ReturnResolutionData::from($input));
        $this->assertSame('400000', $plan['refund_amount']);
        $this->assertSame('0', $plan['debt_cancel_amount']);
        $this->assertNull($plan['opening_limit_remaining']);
        $this->assertNull($plan['credit_limit_remaining']);
        $this->assertSame('300000', $plan['account_balance_after']);
    }

    public function test_legacy_paid_evidence_never_authorizes_cancellation_of_unknown_opening_debt(): void
    {
        $fixture = require dirname(__DIR__, 3).'/Fixtures/Payments/Refunds/fixtures.php';
        $input = $fixture['resolutions']['resolution'];
        $input['payment'] = ['mode' => 'LEGACY_PAID_EVIDENCE', 'evidence_note' => 'Có xác nhận đã trả một phần; chưa chứng minh liên kết nợ đầu.'];
        try {
            (new CalculateReturnResolution)->calculate(ReturnResolutionData::from($input));
            $this->fail('Paid evidence does not prove opening debt.');
        } catch (RefundError $error) {
            $this->assertSame('RETURN_OPENING_EVIDENCE_REQUIRED', $error->errorCode);
        }
    }
}
