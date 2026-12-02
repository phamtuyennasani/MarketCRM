<?php

namespace Database\Factories;

use App\Models\SaleCorrection;
use App\Models\SaleCorrectionLine;
use App\Models\SaleItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SaleCorrectionLine> */
class SaleCorrectionLineFactory extends Factory
{
    public function definition(): array
    {
        return ['sale_item_id' => SaleItem::factory(),
            'sale_id' => fn (array $a) => SaleItem::query()->whereKey($a['sale_item_id'])->firstOrFail()->sale_id,
            'sale_correction_id' => fn (array $a) => SaleCorrection::factory()->price()->create(['sale_id' => $a['sale_id']])->id,
            'sale_group_id' => fn (array $a) => SaleItem::query()->whereKey($a['sale_item_id'])->firstOrFail()->sale_group_id,
            'lot_id' => fn (array $a) => SaleItem::query()->whereKey($a['sale_item_id'])->firstOrFail()->lot_id,
            'product_id' => fn (array $a) => SaleItem::query()->whereKey($a['sale_item_id'])->firstOrFail()->product_id,
            'correction_type' => 'PRICE', 'line_no' => 1, 'basis_version' => 1, 'previous_basis_id' => null,
            'returned_qty_at_basis' => '0.000', 'eligible_qty' => '1.000', 'original_returned_amount_at_basis' => '0',
            'effective_remaining_before' => '15000', 'target_remaining_amount' => '15000', 'new_unit_price' => '15000.0000',
            'exact_amount' => '15000.0000000', 'rounding_allocation' => '0', 'amount_delta' => '0', 'qty' => null,
            'allocated_original_amount' => null, 'effective_void_amount' => null, 'linked_void_delta' => null, 'price_basis_id' => null];
    }
}
