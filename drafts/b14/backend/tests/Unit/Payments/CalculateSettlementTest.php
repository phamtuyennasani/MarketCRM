<?php

declare(strict_types=1);

namespace Tests\Unit\Payments;

use App\Modules\Payments\Services\CalculateSettlement;
use App\Modules\Payments\Services\SettlementPlan;
use App\Modules\Sales\Services\AllocateGroupAmount;
use App\Support\Errors\DomainError;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TypeError;

class CalculateSettlementTest extends TestCase
{
    /** @param array<string,mixed> $vector */
    #[DataProvider('validVectors')]
    public function test_literal_business_oracle(array $vector): void
    {
        $plan = $this->calculate($vector);
        $actual = $plan->toArray();
        foreach (['paid_at_checkout', 'debt_added_at_checkout', 'debt_collection_amount', 'change_amount',
            'retained_amount', 'debt_after', 'payment_status_at_checkout'] as $key) {
            $this->assertSame($vector['expected'][$key], $actual[$key], $key);
        }
        $this->assertSame($vector['inputs']['D'], $actual['debt_before']);
        $this->assertSame($vector['inputs']['S'], $actual['total_sale']);
        $this->assertSame($vector['inputs']['P'], $actual['amount_tendered']);
        $this->assertSame($vector['expected']['components'], $plan->components());
        $this->assertSame($vector['expected']['receipt_kind'], $plan->receiptKind());
        $this->assertSame($vector['expected']['cash_after'], $plan->assertCashCapacity($vector['inputs']['cash_before']));
        foreach (['cash_before', 'cash_after', 'posted_balance'] as $aggregate) {
            $this->assertArrayNotHasKey($aggregate, $actual);
        }
    }

    /** @return iterable<string,array{array<string,mixed>}> */
    public static function validVectors(): iterable
    {
        foreach (self::oracle()['valid_vectors'] as $row) {
            yield $row['id'] => [$row];
        }
    }

    /** @param array<string,mixed> $vector */
    #[DataProvider('invalidVectors')]
    public function test_literal_rejection_oracle(array $vector): void
    {
        $category = $vector['expected_error']['category'];
        if ($category === 'RETAIL_UNDERPAID') {
            try {
                $this->calculate($vector);
                $this->fail('Retail underpayment must be rejected.');
            } catch (DomainError $error) {
                $this->assertSame('RETAIL_PAYMENT_INSUFFICIENT', $error->errorCode);
                $this->assertSame(422, $error->httpStatus);
            }
        } else {
            $this->expectException(OverflowException::class);
            $this->calculate($vector)->assertCashCapacity($vector['inputs']['cash_before']);
        }
        // Atomic rollback of real rows is intentionally tested by feature tests,
        // not inferred here from the calculator's lack of database calls.
    }

    /** @return iterable<string,array{array<string,mixed>}> */
    public static function invalidVectors(): iterable
    {
        foreach (self::oracle()['invalid_vectors'] as $row) {
            yield $row['id'] => [$row];
        }
    }

    #[DataProvider('invalidAmounts')]
    public function test_input_type_and_precision_are_rejected(string $field, mixed $input, string $exception): void
    {
        $args = ['debt' => '1000', 'saleTotal' => '400', 'tendered' => '500'];
        $args[$field] = $input;
        $this->expectException($exception);
        (new CalculateSettlement)->checkout('WHOLESALE', ...$args);
    }

    /** @return array<string,array{string,mixed,class-string<\Throwable>}> */
    public static function invalidAmounts(): array
    {
        return [
            'negative debt' => ['debt', '-1', InvalidArgumentException::class],
            'negative sale total' => ['saleTotal', '-1', InvalidArgumentException::class],
            'negative tender' => ['tendered', '-1', InvalidArgumentException::class],
            'scientific notation' => ['debt', '1e3', InvalidArgumentException::class],
            'fractional money' => ['saleTotal', '400.0', InvalidArgumentException::class],
            'float' => ['tendered', 500.0, TypeError::class],
            'native integer' => ['debt', 1000, TypeError::class],
            'whitespace' => ['tendered', ' 500', InvalidArgumentException::class],
            'currency separators' => ['saleTotal', '4,000', InvalidArgumentException::class],
            'too large input' => ['tendered', '100000000000000000000', OverflowException::class],
        ];
    }

    public function test_rounding_two_fifo_lots_is_not_recalculated_for_settlement(): void
    {
        $allocated = (new AllocateGroupAmount)->allocate('3.030', '12500', [
            ['line_no' => 1, 'lot_id' => 'OLD', 'qty' => '1.015', 'fifo_at' => '2026-12-01T00:00:00Z', 'location_id' => 'SITE', 'balance_id' => 'B1', 'balance_version' => 1],
            ['line_no' => 2, 'lot_id' => 'NEW', 'qty' => '2.015', 'fifo_at' => '2026-12-02T00:00:00Z', 'location_id' => 'SITE', 'balance_id' => 'B2', 'balance_version' => 1],
        ]);
        $this->assertSame(['12688', '25187'], array_column($allocated['items'], 'line_amount'));
        $plan = (new CalculateSettlement)->checkout('WHOLESALE', '1000', $allocated['confirmed_amount'], '40000');
        $this->assertSame('37875', $plan->paidAtCheckout);
        $this->assertSame('1000', $plan->debtCollectionAmount);
        $this->assertSame('1125', $plan->changeAmount);
        $this->assertSame('38875', $plan->retainedAmount);
        $this->assertSame('0', $plan->debtAfter);
    }

    public function test_retail_cannot_be_used_to_hide_an_existing_debt_argument(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CalculateSettlement)->checkout('RETAIL', '1', '400', '500');
    }

    public function test_unknown_sale_kind_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CalculateSettlement)->checkout('OTHER', '0', '400', '500');
    }

    public function test_negative_cash_projection_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CalculateSettlement)->collection('400', '100')->assertCashCapacity('-1');
    }

    public function test_ordinary_strings_are_normalized_without_loss_of_precision(): void
    {
        $plan = (new CalculateSettlement)->checkout('WHOLESALE', '00001000', '0000400', '0000700');
        $this->assertSame('1000', $plan->debtBefore);
        $this->assertSame('400', $plan->paidAtCheckout);
        $this->assertSame('300', $plan->debtCollectionAmount);
        $this->assertSame('700', $plan->debtAfter);
    }

    /** @param array<string,mixed> $vector */
    private function calculate(array $vector): SettlementPlan
    {
        $inputs = $vector['inputs'];

        return $vector['operation'] === 'CHECKOUT'
            ? (new CalculateSettlement)->checkout($vector['sale_kind'], $inputs['D'], $inputs['S'], $inputs['P'])
            : (new CalculateSettlement)->collection($inputs['D'], $inputs['P']);
    }

    /** @return array<string,mixed> */
    private static function oracle(): array
    {
        return json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/Payments/settlement-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
    }
}
