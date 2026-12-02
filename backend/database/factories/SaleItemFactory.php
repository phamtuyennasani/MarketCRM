<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\SaleGroup;
use App\Models\SaleItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SaleItem> */
class SaleItemFactory extends Factory
{
    public function definition(): array
    {
        return ['sale_group_id' => SaleGroup::factory(),
            'sale_id' => fn (array $attributes) => SaleGroup::query()->whereKey($attributes['sale_group_id'])->firstOrFail()->sale_id,
            'product_id' => fn (array $attributes) => SaleGroup::query()->whereKey($attributes['sale_group_id'])->firstOrFail()->product_id,
            'lot_id' => fn (array $attributes) => Lot::factory()->create(['product_id' => $attributes['product_id']])->id,
            'line_no' => 1, 'qty' => '1.000', 'unit_price' => '15000.0000', 'exact_amount' => '15000.0000000',
            'line_amount' => '15000', 'rounding_allocation' => '0'];
    }
}
