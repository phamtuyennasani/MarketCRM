<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Corrections;

use App\Modules\Payments\Corrections\Math\CalculateCorrection;
use App\Modules\Payments\Corrections\Math\CorrectionData;
use App\Modules\Payments\Corrections\Math\CorrectionError;
use App\Modules\Payments\Corrections\Math\CorrectionPlan;
use App\Modules\Payments\Corrections\Math\PostingLimits;
use Brick\Math\BigInteger;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class CalculateCorrectionTest extends TestCase
{
    public static function vectors(): iterable
    {
        $oracle = require dirname(__DIR__, 3).'/Fixtures/Payments/correction-vectors.php';
        foreach ($oracle['vectors'] as $name => [$base, $overrides, $expected]) {
            yield $name => [array_replace($oracle['bases'][$base], $overrides), $expected];
        }
    }

    #[DataProvider('vectors')]
    public function test_literal_oracle_and_independent_conservation(array $input, array $expected): void
    {
        $before = serialize($input);
        try {
            $plan = (new CalculateCorrection)->calculate(CorrectionData::from($input));
        } catch (CorrectionError $error) {
            $this->assertArrayHasKey('error', $expected);
            $this->assertSame($expected['error'], $error->errorCode);
            $this->assertSame($expected['status'], $error->httpStatus);
            $this->assertSame($before, serialize($input));

            return;
        }
        $this->assertArrayNotHasKey('error', $expected);
        $result = $plan->toArray();
        foreach ($expected as $field => $value) {
            $this->assertSame($value, $result[$field], $field);
        }
        $this->assertSame($before, serialize($input));
        $this->assertSame($input['kind'], $result['kind']);
        $ids = [];
        foreach ($result['account_effects'] as $effect) {
            $this->assertNotSame('0', $effect['signed_amount']);
            $this->assertTrue(BigInteger::of($effect['balance_before'])->plus($effect['signed_amount'])->isEqualTo($effect['balance_after']));
            $this->assertFalse(BigInteger::of($effect['balance_after'])->isNegative());
            $this->assertTrue(BigInteger::of($effect['balance_after'])->isLessThanOrEqualTo(CalculateCorrection::MAX_MONEY));
            $ids[] = $effect['account_id'];
        }
        $this->assertSame(count($ids), count(array_unique($ids)));
        $sorted = $ids;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $ids);
        if ($input['kind'] === 'CUSTOMER') {
            $this->assertTrue(BigInteger::of($result['valid_collection'])->plus($result['refund_amount'])->isEqualTo($input['amount']));
            $this->assertTrue(BigInteger::of($result['remaining_attribution'])->plus($input['amount'])->isEqualTo($input['available_amount']));
            $this->assertTrue(BigInteger::of($input['wrong_debt'])->plus($input['amount'])->isEqualTo($result['wrong_debt_after']));
            $this->assertTrue(BigInteger::of($input['correct_debt'])->minus($result['valid_collection'])->isEqualTo($result['correct_debt_after']));
            $this->assertSame('0', $result['cash_delta']);
        } else {
            $this->assertTrue(BigInteger::of($result['paid_after'])->plus($result['debt_collection_after'])->plus($result['refund_amount'])->isEqualTo($result['retained_after']));
            $this->assertTrue(BigInteger::of($result['retained_after'])->plus($result['historical_change'])->isEqualTo($result['amount_tendered']));
            $this->assertTrue(BigInteger::of($result['current_sale_delta'])->plus($result['debt_collection_delta'])->plus($result['refund_delta'])->isEqualTo($result['cash_delta']));
            if ($input['kind'] === 'CHECKOUT_AMOUNT') {
                $this->assertTrue(BigInteger::of($result['paid_after'])->plus($result['credit_after'])->isEqualTo($input['total']));
            }
            foreach (['retained_after', 'paid_after', 'credit_after', 'debt_collection_after', 'refund_amount', 'debt_after'] as $field) {
                $this->assertIsString($result[$field]);
                $this->assertFalse(BigInteger::of($result[$field])->isNegative());
                $this->assertTrue(BigInteger::of($result[$field])->isLessThanOrEqualTo(CalculateCorrection::MAX_MONEY));
            }
        }
    }

    public static function invalidMoney(): iterable
    {
        foreach (['negative' => '-1', 'integer' => 1, 'float' => 1.0, 'scientific' => '1e3', 'decimal' => '1.0', 'plus' => '+1',
            'leading zero' => '01', 'leading space' => ' 1', 'trailing space' => '1 ', 'precision' => '100000000000000000000',
            'empty' => '', 'null' => null, 'true' => true, 'false' => false, 'array' => ['1']] as $name => $value) {
            yield $name => [$value];
        }
    }

    #[DataProvider('invalidMoney')]
    public function test_dto_rejects_coercion_and_noncanonical_money(mixed $invalid): void
    {
        $input = $this->base('customer');
        $input['amount'] = $invalid;
        try {
            CorrectionData::from($input);
            $this->fail('Money input must remain a canonical exact string.');
        } catch (CorrectionError $error) {
            $this->assertSame('CORRECTION_DATA_INVALID', $error->errorCode);
            $this->assertSame(422, $error->httpStatus);
            $this->assertSame('amount', $error->field);
        }
    }

    public static function malformedInputs(): iterable
    {
        yield 'unknown source bypass' => [['skip_proof' => true], null];
        yield 'unknown kind' => [['kind' => 'ARBITRARY_ADJUSTMENT'], null];
        yield 'invalid account id' => [['wrong_account_id' => 'other-customer'], null];
        yield 'null account' => [['correct_account_id' => null], null];
        yield 'missing fact' => [[], 'available_amount'];
    }

    #[DataProvider('malformedInputs')]
    public function test_dto_is_strict_about_complete_supported_facts(array $override, ?string $missing): void
    {
        $input = array_replace($this->base('customer'), $override);
        if ($missing !== null) {
            unset($input[$missing]);
        }
        $this->expectException(CorrectionError::class);
        CorrectionData::from($input);
    }

    public static function limitFailures(): iterable
    {
        yield 'source revision max' => [['source_version' => 4294967295], null, 'source_version'];
        yield 'workflow revision max' => [['correction_version' => 4294967295], null, 'correction_version'];
        yield 'cash version max with applied nonzero delta' => [['cash_version' => 4294967295], null, 'cash_version'];
        yield 'cash cannot go negative' => [['cash_balance' => '1'], null, 'cash_balance'];
        yield 'account version max' => [[], ['version' => 4294967295, 'sequence' => '12'], 'account_version'];
        yield 'account sequence max' => [[], ['version' => 4, 'sequence' => '18446744073709551615'], 'account_sequence'];
    }

    #[DataProvider('limitFailures')]
    public function test_actual_posting_counter_or_cash_limit_rejects_without_mutating_input(array $override, ?array $account, string $field): void
    {
        $plan = $this->calculate('standalone');
        $limits = array_replace($this->limits($plan), $override);
        if ($account !== null) {
            $limits['accounts'][$plan->observedAccountIds[0]] = $account;
        }
        $before = serialize($limits);
        try {
            (new PostingLimits)->check($plan, $limits);
            $this->fail('A real stored counter or balance cannot overflow.');
        } catch (CorrectionError $error) {
            $this->assertSame('PAYMENT_LIMIT_EXCEEDED', $error->errorCode);
            $this->assertSame(422, $error->httpStatus);
            $this->assertSame($field, $error->field);
            $this->assertSame($before, serialize($limits));
        }
    }

    public function test_correct_customer_zero_debt_omits_zero_entry_and_accepts_that_accounts_max_counters(): void
    {
        $plan = $this->calculate('customer', ['correct_debt' => '0']);
        $this->assertCount(1, $plan->accountEffects());
        $limits = $this->limits($plan);
        $correct = '00000000-0000-4000-8000-000000000001';
        $limits['accounts'][$correct] = ['version' => 4294967295, 'sequence' => '18446744073709551615'];
        $result = (new PostingLimits)->check($plan, $limits);
        $this->assertSame(['version_after' => 4294967295, 'sequence_after' => '18446744073709551615'], $result['accounts'][$correct]);
        $this->assertSame(7, $result['cash_version_after']);
        $this->assertSame('10', $result['cash_sequence_after']);
        $this->assertSame('1000000', $result['cash_balance_after']);
    }

    public function test_zero_amount_delta_does_not_bump_or_require_counter_headroom(): void
    {
        $plan = $this->calculate('standalone', ['amount_tendered' => '1000000']);
        $limits = $this->limits($plan);
        $limits['accounts'][$plan->observedAccountIds[0]] = ['version' => 4294967295, 'sequence' => '18446744073709551615'];
        $limits['cash_version'] = 4294967295;
        $limits['cash_sequence'] = '18446744073709551615';
        $limits['cash_balance'] = '99999999999999999999';
        $result = (new PostingLimits)->check($plan, $limits);
        $this->assertSame(4294967295, $result['cash_version_after']);
        $this->assertSame('18446744073709551615', $result['cash_sequence_after']);
        $this->assertSame('99999999999999999999', $result['cash_balance_after']);
        $this->assertSame(['version_after' => 4294967295, 'sequence_after' => '18446744073709551615'], $result['accounts'][$plan->observedAccountIds[0]]);
        $this->assertSame(2, $result['source_version_after']);
        $this->assertSame(2, $result['correction_version_after']);
    }

    public function test_applied_cash_delta_changes_version_but_not_event_sequence_even_at_uint64_max(): void
    {
        $plan = $this->calculate('standalone');
        $limits = $this->limits($plan);
        $limits['cash_sequence'] = '18446744073709551615';
        $result = (new PostingLimits)->check($plan, $limits);
        $this->assertSame('800000', $result['cash_balance_after']);
        $this->assertSame(8, $result['cash_version_after']);
        $this->assertSame('18446744073709551615', $result['cash_sequence_after']);
        $this->assertSame(['version_after' => 5, 'sequence_after' => '13'], $result['accounts'][$plan->observedAccountIds[0]]);
    }

    public function test_closed_source_does_not_change_the_current_cash_projection_or_counters(): void
    {
        $plan = $this->calculate('standalone');
        $limits = $this->limits($plan);
        $limits['apply_cash_projection'] = false;
        $limits['cash_balance'] = '0';
        $limits['cash_version'] = 4294967295;
        $result = (new PostingLimits)->check($plan, $limits);
        $this->assertSame('0', $result['cash_balance_after']);
        $this->assertSame(4294967295, $result['cash_version_after']);
        $this->assertSame('10', $result['cash_sequence_after']);
        $this->assertSame(['version_after' => 5, 'sequence_after' => '13'], $result['accounts'][$plan->observedAccountIds[0]]);
    }

    public function test_last_uint32_and_uint64_values_are_allowed_for_actual_posting_effects(): void
    {
        $plan = $this->calculate('standalone');
        $limits = $this->limits($plan);
        $limits['source_version'] = 4294967294;
        $limits['correction_version'] = 4294967294;
        $limits['cash_version'] = 4294967294;
        $limits['cash_sequence'] = '18446744073709551615';
        $limits['accounts'][$plan->observedAccountIds[0]] = ['version' => 4294967294, 'sequence' => '18446744073709551614'];
        $result = (new PostingLimits)->check($plan, $limits);
        $this->assertSame(4294967295, $result['source_version_after']);
        $this->assertSame(4294967295, $result['correction_version_after']);
        $this->assertSame(4294967295, $result['cash_version_after']);
        $this->assertSame('18446744073709551615', $result['cash_sequence_after']);
        $this->assertSame(['version_after' => 4294967295, 'sequence_after' => '18446744073709551615'], $result['accounts'][$plan->observedAccountIds[0]]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_isolated_bootstrap_does_not_create_a_laravel_application_or_resolve_database_services(): void
    {
        $container = Container::getInstance();
        $this->assertNotInstanceOf(Application::class, $container);
        $this->assertFalse($container->bound('db'));
        $this->assertFalse($container->bound('config'));
        $this->assertNotContains(dirname(__DIR__, 4).'/bootstrap/app.php', get_included_files());
    }

    public function test_a_real_positive_cash_delta_cannot_exceed_money_precision(): void
    {
        $plan = $this->calculate('retail', ['amount_tendered' => '500000']);
        $limits = $this->limits($plan);
        $limits['cash_balance'] = '99999999999999999999';
        try {
            (new PostingLimits)->check($plan, $limits);
            $this->fail('A cash projection actually written above precision must fail.');
        } catch (CorrectionError $error) {
            $this->assertSame('PAYMENT_LIMIT_EXCEEDED', $error->errorCode);
            $this->assertSame('cash_balance', $error->field);
        }
    }

    public static function malformedLimits(): iterable
    {
        yield 'integer sequence' => [['cash_sequence' => 12]];
        yield 'sequence above uint64' => [['cash_sequence' => '18446744073709551616']];
        yield 'string version' => [['cash_version' => '7']];
        yield 'zero version' => [['source_version' => 0]];
        yield 'bool coercion' => [['apply_cash_projection' => 'false']];
        yield 'unknown bypass' => [['ignore_limits' => true]];
        yield 'missing account counters' => [['accounts' => []]];
    }

    #[DataProvider('malformedLimits')]
    public function test_limit_dto_does_not_accept_bypass_or_counter_coercion(array $override): void
    {
        $plan = $this->calculate('standalone');
        $this->expectException(CorrectionError::class);
        (new PostingLimits)->check($plan, array_replace($this->limits($plan), $override));
    }

    private function base(string $name): array
    {
        return (require dirname(__DIR__, 3).'/Fixtures/Payments/correction-vectors.php')['bases'][$name];
    }

    private function calculate(string $name, array $override = []): CorrectionPlan
    {
        return (new CalculateCorrection)->calculate(CorrectionData::from(array_replace($this->base($name), $override)));
    }

    private function limits(CorrectionPlan $plan): array
    {
        $accounts = [];
        foreach ($plan->observedAccountIds as $id) {
            $accounts[$id] = ['version' => 4, 'sequence' => '12'];
        }

        return ['source_version' => 1, 'correction_version' => 1, 'apply_cash_projection' => true,
            'cash_balance' => '1000000', 'cash_version' => 7, 'cash_sequence' => '10', 'accounts' => $accounts];
    }
}
