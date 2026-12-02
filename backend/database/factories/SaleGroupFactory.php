<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SaleGroup> */
class SaleGroupFactory extends Factory
{
    public function definition(): array
    {
        return ['sale_id' => Sale::factory(), 'group_no' => 1, 'product_id' => Product::factory(),
            'total_qty' => '1.000', 'unit_price' => '15000.0000', 'confirmed_amount' => '15000', 'rounding_rule' => 'LARGEST_REMAINDER_FIFO'];
    }
}
