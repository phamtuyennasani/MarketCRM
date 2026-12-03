<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\CashClose;

use App\Modules\Payments\CashClose\Data\CashCountData;
use App\Modules\Payments\CashClose\Data\HandoverProgressData;
use App\Modules\Payments\CashClose\Math\CalculationError;
use App\Modules\Payments\CashClose\Math\CashCountCalculator;
use App\Modules\Payments\CashClose\Math\HandoverCalculator;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class CalculatorTest extends TestCase
{
    /**
     * @return iterable<string,array{array<string,mixed>,array{string,string,string,bool}|string}> */
    public static function counts(): iterable
    {
        yield from (require dirname(__DIR__, 3).'/Fixtures/Payments/CashClose/math.php')['counts'];
    }

    /**
     * @param array<string,mixed> $changes
     * @param array{string,string,string,bool}|string $expected */
    #[DataProvider('counts')]
    public function test_literal_cash_count(array $changes, array|string $expected): void
    {
        $base = (require dirname(__DIR__, 3).'/Fixtures/Payments/CashClose/math.php')['count_base'];
        try {
            $plan = (new CashCountCalculator)->calculate(CashCountData::from([...$base, ...$changes]));
            $this->assertIsArray($expected);
            $this->assertSame($expected, [$plan['expected_amount'], $plan['counted_amount'], $plan['difference_amount'], $plan['requires_variance_approval']]);
            $this->assertSame($plan['requires_variance_approval'], $plan['requires_variance_reason']);
            $this->assertSame(['0', '0'], [$plan['cash_delta'], $plan['debt_delta']]);
        } catch (CalculationError $error) {
            $this->assertIsString($expected);
            $this->assertSame($expected, $error->reason);
        }
    }

    /**
     * @return iterable<string,array{array{mixed,mixed,mixed,mixed},array{string,string,string,string}|string}> */
    public static function allocations(): iterable
    {
        yield from (require dirname(__DIR__, 3).'/Fixtures/Payments/CashClose/math.php')['allocations'];
    }

    /**
     * @param array{mixed,mixed,mixed,mixed} $values
     * @param array{string,string,string,string}|string $expected */
    #[DataProvider('allocations')]
    public function test_literal_allocation_uses_actual_count_without_second_cash_debit(array $values, array|string $expected): void
    {
        try {
            $plan = (new HandoverCalculator)->allocate(array_combine(['counted_amount', 'next_shift_amount', 'manager_amount', 'retained_amount'], $values));
            $this->assertIsArray($expected);
            $this->assertSame($expected, [$plan['counted_amount'], $plan['next_shift_amount'], $plan['manager_amount'], $plan['retained_amount']]);
            $this->assertSame('0', $plan['cash_delta']);
        } catch (CalculationError $error) {
            $this->assertIsString($expected);
            $this->assertSame($expected, $error->reason);
        }
    }

    /**
     * @return iterable<string,array{array{string,string,string},string,mixed,array{string,string,string,string,bool,bool,string}|string}> */
    public static function progress(): iterable
    {
        yield from (require dirname(__DIR__, 3).'/Fixtures/Payments/CashClose/math.php')['progress'];
    }

    /**
     * @param array{string,string,string} $values
     * @param array{string,string,string,string,bool,bool,string}|string $expected */
    #[DataProvider('progress')]
    public function test_literal_actual_receipt_and_paper_resolution_remain_distinct(array $values, string $operation, mixed $amount, array|string $expected): void
    {
        try {
            $data = HandoverProgressData::from(array_combine(['sent_amount', 'accepted_amount', 'documented_amount'], $values));
            $calculator = new HandoverCalculator;
            $plan = $operation === 'ACCEPT' ? $calculator->accept($data, $amount) : $calculator->documentResolution($data, $amount);
            $this->assertIsArray($expected);
            $this->assertSame($expected, [$plan['sent_amount'], $plan['accepted_amount'], $plan['documented_amount'], $plan['outstanding_amount'],
                $plan['resolved'], $plan['accepted_in_full'], $plan['cash_source_amount']]);
            $this->assertSame('0', $plan['cash_delta']);
        } catch (CalculationError $error) {
            $this->assertIsString($expected);
            $this->assertSame($expected, $error->reason);
        }
    }

    public function test_missing_or_untrusted_extra_source_fields_are_rejected(): void
    {
        $base = (require dirname(__DIR__, 3).'/Fixtures/Payments/CashClose/math.php')['count_base'];
        unset($base['opening_amount']);
        try {
            CashCountData::from($base);
            $this->fail('Missing proven source total cannot silently become zero.');
        } catch (CalculationError $error) {
            $this->assertSame(['MISSING_FIELD', 'opening_amount'], [$error->reason, $error->field]);
        }
        try {
            HandoverProgressData::from(['sent_amount' => '500000', 'accepted_amount' => '0', 'documented_amount' => '0', 'approved' => true]);
            $this->fail('A client approval boolean is not proof.');
        } catch (CalculationError $error) {
            $this->assertSame(['UNKNOWN_FIELD', 'approved'], [$error->reason, $error->field]);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_pure_calculators_do_not_boot_a_laravel_application(): void
    {
        $this->assertFalse(class_exists(Application::class, false));
        $this->assertArrayNotHasKey('app', $GLOBALS);
    }
}
