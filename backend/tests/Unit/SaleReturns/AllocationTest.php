<?php

declare(strict_types=1);

namespace Tests\Unit\SaleReturns;

use App\Modules\Sales\Services\AllocatePriceCorrection;
use App\Modules\Sales\Services\AllocateReturnAmount;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AllocationTest extends TestCase
{
    #[DataProvider('cumulativeCases')]
    public function test_original_cumulative_values_are_exact(string $qty, string $amount, string $returned, string $expected): void
    {
        $this->assertSame($expected, (new AllocateReturnAmount)->cumulative($qty, $amount, $returned));
    }

    public static function cumulativeCases(): array
    {
        return [['3', '10', '1', '3'], ['3', '10', '2', '7'], ['3', '10', '3', '10'],
            ['3', '1', '1.500', '1'], ['37.875', '568125', '1.001', '15015'], ['10', '0', '10', '0'],
            ['999999999999999.999', '99999999999999999999', '999999999999999.999', '99999999999999999999']];
    }

    #[DataProvider('invalidCumulativeCases')]
    public function test_cumulative_rejects_float_precision_negative_cap_and_overflow(mixed $q, mixed $a, mixed $r, string $error): void
    {
        $this->expectException($error);
        (new AllocateReturnAmount)->cumulative($q, $a, $r);
    }

    public static function invalidCumulativeCases(): array
    {
        return [[10.0, '100', '1', InvalidArgumentException::class], ['10', 100.0, '1', InvalidArgumentException::class],
            ['10', '100', 1.0, InvalidArgumentException::class], ['1.0001', '100', '1', InvalidArgumentException::class],
            ['10', '1.1', '1', InvalidArgumentException::class], ['0', '1', '0', InvalidArgumentException::class],
            ['10', '-1', '1', InvalidArgumentException::class], ['10', '100', '-1', InvalidArgumentException::class],
            ['10', '100', '10.001', InvalidArgumentException::class], ['1e1', '100', '1', InvalidArgumentException::class],
            ['1000000000000000', '1', '1', OverflowException::class], ['10', '100000000000000000000', '1', OverflowException::class]];
    }

    public function test_mixed_fragments_have_stable_order_and_nonnegative_net_even_when_linked_delta_changes_sign(): void
    {
        $item = $this->item(['original_amount' => '2']);
        $item['price_basis'] = $this->basis('basis-1', 1, '0', '10', '0', '1');
        $result = (new AllocateReturnAmount)->allocate([$item], [
            ['sale_item_id' => 'item-1', 'qty' => '5', 'disposition' => 'DESTROY'],
            ['sale_item_id' => 'item-1', 'qty' => '3', 'disposition' => 'SELLABLE'],
            ['sale_item_id' => 'item-1', 'qty' => '2', 'disposition' => 'HOLD'],
        ]);
        $this->assertSame([1, 2, 0], array_column($result['items'], 'input_index'));
        $this->assertSame(['SELLABLE', 'HOLD', 'DESTROY'], array_column($result['items'], 'disposition'));
        $this->assertSame(['1', '0', '1'], array_column($result['items'], 'allocated_return_amount'));
        $this->assertSame(['0', '1', '0'], array_column($result['items'], 'effective_return_amount'));
        $this->assertSame(['1', '-1', '1'], array_column($result['items'], 'linked_revenue_delta'));
        $this->assertSame(['0.000', '3.000', '5.000'], array_column($result['items'], 'basis_consumed_before'));
        $this->assertSame(['total_qty' => '10.000', 'total_original_amount' => '2', 'total_effective_amount' => '1', 'price_reversal_delta' => '1'], $result['totals']);
        $single = (new AllocateReturnAmount)->allocate([$item], [['sale_item_id' => 'item-1', 'qty' => '10', 'disposition' => 'SELLABLE']]);
        $this->assertSame($single['totals'], $result['totals']);
    }

    #[DataProvider('partialPriceCases')]
    public function test_partial_before_correction_then_return_uses_only_remaining_basis(string $target, array $net, array $linked): void
    {
        $item = $this->item(['returned_qty' => '3', 'returned_original_amount' => '30']);
        $item['price_basis'] = $this->basis('basis-1', 1, '3', '7', '30', $target);
        $result = (new AllocateReturnAmount)->allocate([$item], [
            ['sale_item_id' => 'item-1', 'qty' => '3', 'disposition' => 'SELLABLE'],
            ['sale_item_id' => 'item-1', 'qty' => '4', 'disposition' => 'HOLD'],
        ]);
        $this->assertSame(['30', '40'], array_column($result['items'], 'allocated_return_amount'));
        $this->assertSame($net, array_column($result['items'], 'effective_return_amount'));
        $this->assertSame($linked, array_column($result['items'], 'linked_revenue_delta'));
        $this->assertSame($target, $result['totals']['total_effective_amount']);
    }

    public static function partialPriceCases(): array
    {
        return [['56', ['24', '32'], ['6', '8']], ['84', ['36', '48'], ['-6', '-8']]];
    }

    public function test_multiple_price_versions_leave_prior_returns_unchanged_and_full_return_consumes_net_revenue(): void
    {
        $returns = new AllocateReturnAmount;
        $prices = new AllocatePriceCorrection($returns);
        $first = $prices->allocate([['sale_group_id' => 'group-1', 'new_unit_price' => '12']], [$this->item()]);
        $this->assertSame('20', $first['totals']['total_revenue_delta']);
        $state = $this->item(['price_basis' => $this->basis('basis-1', 1, '0', '10', '0', '120')]);
        $return1 = $returns->allocate([$state], [['sale_item_id' => 'item-1', 'qty' => '2', 'disposition' => 'SELLABLE']]);
        $this->assertSame('24', $return1['totals']['total_effective_amount']);
        $state = [...$state, 'returned_qty' => '2', 'returned_original_amount' => '20', 'basis_consumed_qty' => '2', 'basis_returned_amount' => '24'];
        $second = $prices->allocate([['sale_group_id' => 'group-1', 'new_unit_price' => '8']], [$state]);
        $this->assertSame('96', $second['items'][0]['effective_remaining_before']);
        $this->assertSame('64', $second['items'][0]['target_remaining_amount']);
        $this->assertSame('-32', $second['totals']['total_revenue_delta']);
        $this->assertSame(2, $second['items'][0]['basis_version']);
        $this->assertSame('basis-1', $second['items'][0]['previous_basis_id']);
        $state = [...$state, 'price_basis' => $this->basis('basis-2', 2, '2', '8', '20', '64'), 'basis_consumed_qty' => '0', 'basis_returned_amount' => '0'];
        $later = $returns->allocate([$state], [
            ['sale_item_id' => 'item-1', 'qty' => '3', 'disposition' => 'SELLABLE'],
            ['sale_item_id' => 'item-1', 'qty' => '5', 'disposition' => 'HOLD'],
        ]);
        $this->assertSame(['24', '40'], array_column($later['items'], 'effective_return_amount'));
        $this->assertSame(['6', '10'], array_column($later['items'], 'linked_revenue_delta'));
        $this->assertSame('24', $return1['totals']['total_effective_amount']);
        $this->assertSame(0, 100 + (int) $first['totals']['total_revenue_delta'] + (int) $second['totals']['total_revenue_delta']
            - (int) $return1['totals']['total_effective_amount'] - (int) $later['totals']['total_effective_amount']);
    }

    public function test_price_target_largest_remainder_uses_original_fifo_for_ties(): void
    {
        $late = $this->item(['original_qty' => '0.500', 'original_amount' => '1', 'fifo_at' => '2026-12-02T01:00:00.000001Z']);
        $early = $this->item(['sale_item_id' => 'item-2', 'lot_id' => 'lot-2', 'line_no' => 2, 'original_qty' => '0.500', 'original_amount' => '1']);
        $third = $this->item(['sale_item_id' => 'item-3', 'lot_id' => 'lot-3', 'line_no' => 3, 'original_qty' => '0.500', 'original_amount' => '1']);
        $result = (new AllocatePriceCorrection(new AllocateReturnAmount))->allocate([['sale_group_id' => 'group-1', 'new_unit_price' => '1']], [$third, $late, $early]);
        $this->assertSame('2', $result['groups'][0]['confirmed_amount']);
        $this->assertSame(['0', '1', '1'], array_column($result['items'], 'target_remaining_amount'));
        $this->assertSame(['0', '1', '1'], array_column($result['items'], 'rounding_allocation'));
        $this->assertSame(['0.5000000', '0.5000000', '0.5000000'], array_column($result['items'], 'exact_amount'));
        $this->assertSame('-1', $result['totals']['total_revenue_delta']);
    }

    public function test_price_groups_can_share_product_and_lot_without_merging_basis(): void
    {
        $first = $this->item();
        $second = $this->item(['sale_item_id' => 'item-2', 'sale_group_id' => 'group-2', 'line_no' => 2]);
        $result = (new AllocatePriceCorrection(new AllocateReturnAmount))->allocate([
            ['sale_group_id' => 'group-1', 'new_unit_price' => '0'], ['sale_group_id' => 'group-2', 'new_unit_price' => '20'],
        ], [$second, $first]);
        $this->assertSame(['0', '200'], array_column($result['items'], 'target_remaining_amount'));
        $this->assertSame('0', $result['totals']['total_revenue_delta']);
        $this->assertSame('20.000', $result['totals']['affected_qty']);
    }

    public function test_combined_fragment_cap_is_checked_before_allocating_any_fragment(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AllocateReturnAmount)->allocate([$this->item()], [
            ['sale_item_id' => 'item-1', 'qty' => '6', 'disposition' => 'SELLABLE'],
            ['sale_item_id' => 'item-1', 'qty' => '5', 'disposition' => 'HOLD'],
        ]);
    }

    public function test_duplicate_item_disposition_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AllocateReturnAmount)->allocate([$this->item()], array_fill(0, 2, ['sale_item_id' => 'item-1', 'qty' => '1', 'disposition' => 'SELLABLE']));
    }

    #[DataProvider('inconsistentHistoryCases')]
    public function test_inconsistent_history_is_rejected_without_recomputing_away_the_error(array $changes): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AllocateReturnAmount)->inspect($this->item($changes));
    }

    public static function inconsistentHistoryCases(): array
    {
        return [[['returned_qty' => '1', 'returned_original_amount' => '9']],
            [['basis_consumed_qty' => '1']], [['basis_returned_amount' => '1']],
            [['price_basis' => ['id' => 'basis-1', 'basis_version' => 1, 'returned_qty_at_basis' => '0', 'eligible_qty' => '9', 'original_returned_amount_at_basis' => '0', 'target_remaining_amount' => '1']]],
            [['price_basis' => ['id' => 'basis-1', 'basis_version' => 1, 'returned_qty_at_basis' => '0', 'original_returned_amount_at_basis' => '0']]],
            [['original_qty' => 10.0]]];
    }

    public function test_price_basis_version_overflow_is_rejected(): void
    {
        $this->expectException(OverflowException::class);
        (new AllocatePriceCorrection(new AllocateReturnAmount))->allocate([['sale_group_id' => 'group-1', 'new_unit_price' => '10']],
            [$this->item(['price_basis' => $this->basis('basis-max', 4294967295, '0', '10', '0', '100')])]);
    }

    public function test_price_amount_overflow_is_rejected(): void
    {
        $this->expectException(OverflowException::class);
        (new AllocatePriceCorrection(new AllocateReturnAmount))->allocate([['sale_group_id' => 'group-1', 'new_unit_price' => '99999999999999.9999']],
            [$this->item(['original_qty' => '999999999999999.999'])]);
    }

    private function item(array $changes = []): array
    {
        return [...['sale_item_id' => 'item-1', 'sale_group_id' => 'group-1', 'lot_id' => 'lot-1', 'product_id' => 'product-1',
            'line_no' => 1, 'fifo_at' => '2026-12-02T01:00:00.000000Z', 'original_qty' => '10', 'original_amount' => '100',
            'returned_qty' => '0', 'returned_original_amount' => '0', 'price_basis' => null, 'basis_consumed_qty' => '0', 'basis_returned_amount' => '0'], ...$changes];
    }

    private function basis(string $id, int $version, string $r0, string $q, string $originalAtStart, string $target): array
    {
        return ['id' => $id, 'basis_version' => $version, 'returned_qty_at_basis' => $r0, 'eligible_qty' => $q,
            'original_returned_amount_at_basis' => $originalAtStart, 'target_remaining_amount' => $target];
    }
}
