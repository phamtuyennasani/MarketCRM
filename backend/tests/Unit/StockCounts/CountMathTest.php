<?php

namespace Tests\Unit\StockCounts;

use App\Modules\Inventory\Services\CountMath;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CountMathTest extends TestCase
{
    public function test_an_unentered_actual_is_not_a_confirmed_zero(): void
    {
        $math = new CountMath;
        $this->assertSame(['book_qty' => '2.005', 'actual_qty' => null, 'new_waste_qty' => '0.005', 'expected_qty' => '2.000', 'adjustment_qty' => null], $math->line('2.005', null, '0.005'));
        $this->assertSame(['book_qty' => '2.005', 'actual_qty' => '0.000', 'new_waste_qty' => '0.005', 'expected_qty' => '2.000', 'adjustment_qty' => '-2.000'], $math->line('2.005', '0', '0.005'));
    }

    public function test_new_waste_is_subtracted_once_before_the_count_adjustment(): void
    {
        $this->assertSame(['book_qty' => '100.000', 'actual_qty' => '95.875', 'new_waste_qty' => '3.125', 'expected_qty' => '96.875', 'adjustment_qty' => '-1.000'], (new CountMath)->line('100', '95.875', '3.125'));
        $this->assertSame('0.001', (new CountMath)->line('0', '0.001')['adjustment_qty']);
        $this->assertSame('0.000', (new CountMath)->line('1', '0', '1')['adjustment_qty']);
    }

    public function test_totals_preserve_signed_differences_but_do_not_invent_missing_actuals(): void
    {
        $math = new CountMath;
        $lines = [$math->line('2.005', '3', '0.005'), $math->line('10', '6', '3')];
        $this->assertSame(['book_qty' => '12.005', 'actual_qty' => '9.000', 'new_waste_qty' => '3.005', 'expected_qty' => '9.000', 'adjustment_qty' => '0.000'], $math->totals($lines));
        $lines[] = $math->line('1', null);
        $this->assertSame(['book_qty' => '13.005', 'actual_qty' => null, 'new_waste_qty' => '3.005', 'expected_qty' => '10.000', 'adjustment_qty' => null], $math->totals($lines));
        $this->assertSame(['book_qty' => '0.000', 'actual_qty' => '0.000', 'new_waste_qty' => '0.000', 'expected_qty' => '0.000', 'adjustment_qty' => '0.000'], $math->totals([]));
    }

    /** @return list<array{mixed,mixed,mixed}> */
    public static function invalidInputs(): array
    {
        return [[1.0, '0', '0'], ['1', 0, '0'], ['1', '0', 0.0], ['1.0001', '0', '0'], ['1', '0.0001', '0'], ['1', '0', '0.0001'], ['-1', '0', '0'], ['1', '-0.001', '0'], ['1', '0', '-0.001'], ['1', '0', '1.001'], ['1e3', '0', '0'], ['1', '', '0'], ['1', ' 0', '0']];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_or_lossy_inputs_are_rejected(mixed $book, mixed $actual, mixed $waste): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CountMath)->line($book, $actual, $waste);
    }

    public function test_exact_maximum_database_quantity_is_preserved(): void
    {
        $this->assertSame('999999999999999.999', (new CountMath)->line('999999999999999.999', '0')['expected_qty']);
        $this->expectException(OverflowException::class);
        (new CountMath)->line('1000000000000000', '0');
    }

    public function test_total_overflow_is_rejected_without_rounding_or_clamping(): void
    {
        $math = new CountMath;
        $this->expectException(OverflowException::class);
        $math->totals([$math->line('999999999999999.999', '0'), $math->line('0.001', '0')]);
    }
}
