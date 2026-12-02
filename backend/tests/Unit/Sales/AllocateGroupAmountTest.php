<?php

declare(strict_types=1);

namespace Tests\Unit\Sales;

use App\Modules\Sales\Services\AllocateGroupAmount;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TypeError;

class AllocateGroupAmountTest extends TestCase
{
    public function test_split_three_point_zero_three_kg_keeps_37875_dong(): void
    {
        $service = new AllocateGroupAmount;
        $split = $service->allocate('3.030', '12500', [$this->item(1, 'A', '1.015'), $this->item(2, 'B', '2.015', '2026-12-02T00:00:00Z')]);
        $single = $service->allocate('3.030', '12500', [$this->item(1, 'A', '3.030')]);
        $this->assertSame('37875', $split['confirmed_amount']);
        $this->assertSame($single['confirmed_amount'], $split['confirmed_amount']);
        $this->assertSame(['12687.5000000', '25187.5000000'], array_column($split['items'], 'exact_amount'));
        $this->assertSame(['12688', '25187'], array_column($split['items'], 'line_amount'));
        $this->assertSame(['1', '0'], array_column($split['items'], 'rounding_allocation'));
    }

    public function test_largest_fraction_is_used_before_fifo_age(): void
    {
        $result = (new AllocateGroupAmount)->allocate('0.006', '200', [$this->item(1, 'A', '0.001'), $this->item(2, 'B', '0.002'), $this->item(3, 'C', '0.003', '2026-12-03T00:00:00Z')]);
        $this->assertSame('1', $result['confirmed_amount']);
        $this->assertSame(['0', '0', '1'], array_column($result['items'], 'line_amount'));
        $this->assertSame(['0.2000000', '0.4000000', '0.6000000'], array_column($result['items'], 'exact_amount'));
    }

    public function test_equal_fractions_use_fifo_then_lot_id_without_reordering_items(): void
    {
        $input = [$this->item(1, 'C', '0.001', '2026-12-03T00:00:00Z'), $this->item(9, 'B', '0.001'), $this->item(8, 'A', '0.001')];
        $result = (new AllocateGroupAmount)->allocate('0.003', '500', $input);
        $this->assertSame('2', $result['confirmed_amount']);
        $this->assertSame(['C', 'B', 'A'], array_column($result['items'], 'lot_id'));
        $this->assertSame(['0', '1', '1'], array_column($result['items'], 'line_amount'));
        $this->assertArrayNotHasKey('line_amount', $input[0]);
    }

    public function test_half_up_boundary_and_zero_price_are_explicit(): void
    {
        $service = new AllocateGroupAmount;
        $this->assertSame('1', $service->allocate('0.001', '500', [$this->item(1, 'A', '0.001')])['confirmed_amount']);
        $zero = $service->allocate('3.030', '0', [$this->item(1, 'A', '1.015'), $this->item(2, 'B', '2.015')]);
        $this->assertSame('0', $zero['confirmed_amount']);
        $this->assertSame(['0', '0'], array_column($zero['items'], 'line_amount'));
        $this->assertSame(['0', '0'], array_column($zero['items'], 'rounding_allocation'));
    }

    public function test_totals_match_an_independent_integer_oracle_across_eighteen_splits_and_prices(): void
    {
        foreach ([[1015, 2015], [1, 1, 1], [7, 13, 29, 31], [999, 1], [1000], [123, 456, 789]] as $parts) {
            foreach ([1, 125000000, 132456178] as $priceUnits) {
                $kg = fn (int $milli): string => intdiv($milli, 1000).'.'.str_pad((string) ($milli % 1000), 3, '0', STR_PAD_LEFT);
                $price = intdiv($priceUnits, 10000).'.'.str_pad((string) ($priceUnits % 10000), 4, '0', STR_PAD_LEFT);
                $items = array_map(fn (int $part, int $index) => $this->item($index + 1, 'LOT-'.$index, $kg($part)), $parts, array_keys($parts));
                $result = (new AllocateGroupAmount)->allocate($kg(array_sum($parts)), $price, $items);
                $expected = intdiv(array_sum($parts) * $priceUnits + 5000000, 10000000);
                $this->assertSame((string) $expected, $result['confirmed_amount']);
                $this->assertSame($expected, array_sum(array_map('intval', array_column($result['items'], 'line_amount'))));
                foreach ($result['items'] as $index => $item) {
                    $floor = intdiv($parts[$index] * $priceUnits, 10000000);
                    $this->assertContains($item['rounding_allocation'], ['0', '1']);
                    $this->assertSame($floor + (int) $item['rounding_allocation'], (int) $item['line_amount']);
                }
            }
        }
    }

    #[DataProvider('invalidGroups')]
    public function test_invalid_groups_fail_before_returning_an_amount(string $qty, string $price, array $items): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AllocateGroupAmount)->allocate($qty, $price, $items);
    }

    public static function invalidGroups(): array
    {
        $item = ['line_no' => 1, 'lot_id' => 'A', 'qty' => '1.000', 'fifo_at' => '2026-12-01T00:00:00Z', 'location_id' => 'SITE', 'balance_id' => 'BALANCE-A', 'balance_version' => 1];

        return [
            'empty allocations' => ['1', '15000', []], 'zero quantity' => ['0', '15000', [$item]],
            'negative quantity' => ['-1', '15000', [$item]], 'negative price' => ['1', '-1', [$item]],
            'excess price precision' => ['1', '15000.00001', [$item]], 'quantity mismatch' => ['2', '15000', [$item]],
            'zero item' => ['1', '15000', [array_replace($item, ['qty' => '0'])]],
            'duplicate line and lot' => ['2', '15000', [$item, $item]],
            'relative FIFO time' => ['1', '15000', [array_replace($item, ['fifo_at' => 'tomorrow'])]],
        ];
    }

    public function test_float_price_is_rejected(): void
    {
        $this->expectException(TypeError::class);
        (new AllocateGroupAmount)->allocate('1', 15000.1, [$this->item(1, 'A', '1')]);
    }

    public function test_money_overflow_is_rejected(): void
    {
        $this->expectException(OverflowException::class);
        (new AllocateGroupAmount)->allocate('1000001', '99999999999999.9999', [$this->item(1, 'A', '1000001')]);
    }

    private function item(int $number, string $lot, string $qty, string $time = '2026-12-01T00:00:00Z'): array
    {
        return ['line_no' => $number, 'lot_id' => $lot, 'qty' => $qty, 'fifo_at' => $time, 'location_id' => 'SITE', 'balance_id' => 'BALANCE-'.$lot, 'balance_version' => 1];
    }
}
