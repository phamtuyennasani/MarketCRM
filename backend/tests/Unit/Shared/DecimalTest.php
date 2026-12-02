<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Support\Decimal\Money;
use App\Support\Decimal\Quantity;
use App\Support\Decimal\UnitPrice;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DecimalTest extends TestCase
{
    public function test_decimal_strings_are_canonical_and_json_values_stay_strings(): void
    {
        $this->assertSame('12.350', Quantity::of('0012.35')->toString());
        $this->assertSame('12500.0000', UnitPrice::of('12500')->toString());
        $this->assertSame('37875', (string) Money::of('37875'));
        $this->assertSame('0.000', (string) Quantity::of('-0.000'));
        $this->assertSame('"99999999999999999999"', json_encode(Money::of('99999999999999999999'), JSON_THROW_ON_ERROR));
    }

    #[DataProvider('invalidInputProvider')]
    public function test_quantity_rejects_non_string_or_non_decimal_input(mixed $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        Quantity::of($input);
    }

    public static function invalidInputProvider(): array
    {
        return [
            'float' => [12.35],
            'integer' => [12],
            'null' => [null],
            'bool' => [true],
            'comma separator' => ['12,350'],
            'exponent' => ['1e3'],
            'whitespace' => [' 12.350 '],
            'empty' => [''],
            'plus sign' => ['+12.350'],
            'missing integer' => ['.350'],
            'trailing dot' => ['12.'],
            'newline' => ["12.350\n"],
        ];
    }

    #[DataProvider('excessPrecisionProvider')]
    public function test_inputs_with_excess_fractional_digits_are_rejected_instead_of_rounded(string $class, string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        $class::of($input);
    }

    public static function excessPrecisionProvider(): array
    {
        return [
            [Quantity::class, '1.2345'],
            [Quantity::class, '1.2340'],
            [UnitPrice::class, '1.00001'],
            [Money::class, '100.5'],
            [Money::class, '100.0'],
        ];
    }

    public function test_signed_arithmetic_is_exact_and_does_not_mutate_inputs(): void
    {
        $original = Quantity::of('0.100');
        $this->assertSame('0.300', (string) $original->plus(Quantity::of('0.200')));
        $this->assertSame('-0.250', (string) $original->minus(Quantity::of('0.350')));
        $this->assertSame('0.100', (string) $original);
        $this->assertSame('-0.100', (string) $original->negated());
        $this->assertSame('99999999999999999999', (string) Money::of('99999999999999999998')->plus(Money::of('1')));
        $this->assertSame('-100', (string) Money::of('25')->minus(Money::of('125')));
        $this->assertTrue(Money::of('-100')->isNegative());
        $this->assertTrue($original->isPositive());
        $this->assertTrue(Quantity::of('0')->isZero());
        $this->assertSame(0, Quantity::of('1')->compareTo(Quantity::of('1.000')));
        $this->assertSame(-1, Quantity::of('0.999')->compareTo(Quantity::of('1.000')));
    }

    public function test_different_units_cannot_be_combined(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::of('1')->plus(Quantity::of('1'));
    }

    #[DataProvider('rangeProvider')]
    public function test_signed_database_limits_are_exact(string $class, string $maximum): void
    {
        $this->assertSame($maximum, (string) $class::of($maximum));
        $this->assertSame('-'.$maximum, (string) $class::of('-'.$maximum));
    }

    public static function rangeProvider(): array
    {
        return [
            [Quantity::class, '999999999999999.999'],
            [UnitPrice::class, '99999999999999.9999'],
            [Money::class, '99999999999999999999'],
        ];
    }

    #[DataProvider('overflowInputProvider')]
    public function test_input_overflow_is_rejected(string $class, string $input): void
    {
        $this->expectException(OverflowException::class);
        $class::of($input);
    }

    public static function overflowInputProvider(): array
    {
        return [
            [Quantity::class, '1000000000000000.000'],
            [Quantity::class, '-1000000000000000.000'],
            [UnitPrice::class, '100000000000000.0000'],
            [Money::class, '100000000000000000000'],
        ];
    }

    public function test_arithmetic_overflow_is_rejected(): void
    {
        $this->expectException(OverflowException::class);
        Quantity::of('999999999999999.999')->plus(Quantity::of('0.001'));
    }

    public function test_negative_arithmetic_overflow_is_rejected(): void
    {
        $this->expectException(OverflowException::class);
        Money::of('-99999999999999999999')->minus(Money::of('1'));
    }

    public function test_quantity_times_price_is_exact_until_group_is_rounded(): void
    {
        $price = UnitPrice::of('12500');
        $group = $price->amountFor(Quantity::of('3.030'));
        $firstLot = $price->amountFor(Quantity::of('1.015'));
        $secondLot = $price->amountFor(Quantity::of('2.015'));

        $this->assertSame('37875.0000000', (string) $group);
        $this->assertSame('12687.5000000', (string) $firstLot);
        $this->assertSame('25187.5000000', (string) $secondLot);
        $this->assertSame('37875', (string) Money::fromRoundedDecimal($group));
        $this->assertSame('37875.0000000', (string) $firstLot->plus($secondLot));
    }

    #[DataProvider('roundingProvider')]
    public function test_money_half_up_rounding_is_explicit_for_calculated_amounts(string $amount, string $expected): void
    {
        $this->assertSame($expected, (string) Money::fromRoundedDecimal($amount));
    }

    public static function roundingProvider(): array
    {
        return [['1.49', '1'], ['1.50', '2'], ['-1.49', '-1'], ['-1.50', '-2'], ['0.5', '1'], ['-0.5', '-1']];
    }

    public function test_rounding_cannot_silently_overflow_money(): void
    {
        $this->expectException(OverflowException::class);
        Money::fromRoundedDecimal('99999999999999999999.5');
    }

    public function test_rounding_refuses_float_even_when_called_explicitly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::fromRoundedDecimal(1.5);
    }
}
