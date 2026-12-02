<?php

declare(strict_types=1);

namespace Tests\Unit\Sales;

use App\Modules\Sales\Services\AllocateFifo;
use App\Support\Errors\DomainError;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AllocateFifoTest extends TestCase
{
    public function test_eight_then_four_kg_are_allocated_without_mutating_input(): void
    {
        $stocks = [$this->stock('A', '8'), $this->stock('B', '30', '2026-12-02T00:00:00Z')];
        $before = $stocks;
        $groups = (new AllocateFifo)->allocate([['product_id' => 'P1', 'total_qty' => '12']], $stocks);
        $this->assertSame($before, $stocks);
        $this->assertSame('12.000', $groups[0]['total_qty']);
        $this->assertSame(['A', 'B'], array_column($groups[0]['items'], 'lot_id'));
        $this->assertSame(['8.000', '4.000'], array_column($groups[0]['items'], 'qty'));
        $this->assertSame([1, 2], array_column($groups[0]['items'], 'line_no'));
        $this->assertSame([7, 7], array_column($groups[0]['items'], 'balance_version'));
    }

    public function test_fifo_sorts_absolute_time_then_lot_id_instead_of_input_order(): void
    {
        $groups = (new AllocateFifo)->allocate([['product_id' => 'P1', 'total_qty' => '2']], [
            $this->stock('C', '1', '2026-12-01T18:00:00.000002Z'),
            $this->stock('B', '1', '2026-12-02T01:00:00.000001+07:00'), $this->stock('A', '1', '2026-12-01 18:00:00.000001'),
        ]);
        $this->assertSame(['A', 'B'], array_column($groups[0]['items'], 'lot_id'));
        $this->assertSame(['2026-12-01T18:00:00.000001Z', '2026-12-01T18:00:00.000001Z'], array_column($groups[0]['items'], 'fifo_at'));
    }

    public function test_same_product_price_groups_consume_one_virtual_balance(): void
    {
        $groups = (new AllocateFifo)->allocate([['product_id' => 'P1', 'total_qty' => '6'], ['product_id' => 'P1', 'total_qty' => '6']],
            [$this->stock('A', '8'), $this->stock('B', '30', '2026-12-02T00:00:00Z')]);
        $this->assertSame(['6.000'], array_column($groups[0]['items'], 'qty'));
        $this->assertSame(['A', 'B'], array_column($groups[1]['items'], 'lot_id'));
        $this->assertSame(['2.000', '4.000'], array_column($groups[1]['items'], 'qty'));
        $this->assertSame([2, 3], array_column($groups[1]['items'], 'line_no'));
        $this->assertSame([1, 2], array_column($groups, 'group_no'));
    }

    public function test_products_are_isolated_and_line_numbers_are_global(): void
    {
        $groups = (new AllocateFifo)->allocate([['product_id' => 'P2', 'total_qty' => '0.125'], ['product_id' => 'P1', 'total_qty' => '1.015']],
            [$this->stock('A', '2'), $this->stock('B', '0.125', product: 'P2')]);
        $this->assertSame(['P2', 'P1'], array_column($groups, 'product_id'));
        $items = array_merge(...array_column($groups, 'items'));
        $this->assertSame(['B', 'A'], array_column($items, 'lot_id'));
        $this->assertSame([1, 2], array_column($items, 'line_no'));
    }

    public function test_shortage_does_not_reuse_an_earlier_group_or_another_product(): void
    {
        try {
            (new AllocateFifo)->allocate([['product_id' => 'P1', 'total_qty' => '8'], ['product_id' => 'P1', 'total_qty' => '4.001']],
                [$this->stock('A', '12'), $this->stock('B', '999', product: 'P2')]);
            $this->fail('Unrelated stock must not cover the shortage.');
        } catch (DomainError $error) {
            $this->assertSame('INSUFFICIENT_STOCK', $error->errorCode);
            $this->assertSame(409, $error->httpStatus);
            $this->assertSame(['group_no' => 2, 'product_id' => 'P1', 'requested_qty' => '4.001', 'available_qty' => '4.000'], $error->details);
        }
    }

    public function test_zero_balances_do_not_produce_empty_items(): void
    {
        $groups = (new AllocateFifo)->allocate([['product_id' => 'P1', 'total_qty' => '1']], [$this->stock('A', '0'), $this->stock('B', '1')]);
        $this->assertCount(1, $groups[0]['items']);
        $this->assertSame('B', $groups[0]['items'][0]['lot_id']);
    }

    public function test_empty_stock_returns_a_business_shortage(): void
    {
        $this->expectException(DomainError::class);
        $this->expectExceptionMessage('Không đủ hàng bán được');
        (new AllocateFifo)->allocate([['product_id' => 'P1', 'total_qty' => '1']], []);
    }

    #[DataProvider('invalidCases')]
    public function test_invalid_quantities_or_candidates_are_rejected(string $quantity, string $stock, string $time, bool $duplicate): void
    {
        $this->expectException(InvalidArgumentException::class);
        $candidate = $this->stock('A', $stock, $time);
        (new AllocateFifo)->allocate([['product_id' => 'P1', 'total_qty' => $quantity]], $duplicate ? [$candidate, $candidate] : [$candidate]);
    }

    public static function invalidCases(): array
    {
        return [
            'duplicate balance' => ['1', '2', '2026-12-01T00:00:00Z', true],
            'negative balance' => ['1', '-1', '2026-12-01T00:00:00Z', false],
            'zero requested' => ['0', '2', '2026-12-01T00:00:00Z', false],
            'excess precision' => ['1.0001', '2', '2026-12-01T00:00:00Z', false],
            'relative date would use system time' => ['1', '2', 'tomorrow', false],
        ];
    }

    public function test_header_total_cannot_overflow_quantity_precision(): void
    {
        $this->expectException(OverflowException::class);
        (new AllocateFifo)->allocate([['product_id' => 'P1', 'total_qty' => '999999999999999.999'], ['product_id' => 'P2', 'total_qty' => '0.001']],
            [$this->stock('A', '999999999999999.999'), $this->stock('B', '1', product: 'P2')]);
    }

    private function stock(string $lot, string $qty, string $time = '2026-12-01T18:00:00Z', string $product = 'P1'): array
    {
        return ['product_id' => $product, 'lot_id' => $lot, 'location_id' => 'SITE-A', 'balance_id' => 'BALANCE-'.$lot, 'qty' => $qty, 'version' => 7, 'fifo_at' => $time];
    }
}
