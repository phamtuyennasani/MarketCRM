<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\PurchasePlanLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PurchasePlanLine> */
class PurchasePlanLineFactory extends Factory
{
    public function definition(): array
    {
        return ['purchase_plan_id' => PurchasePlan::factory()->sent(), 'product_id' => Product::factory(), 'line_no' => 1,
            'expected_date' => fn (array $attributes) => PurchasePlan::query()->whereKey($attributes['purchase_plan_id'])->firstOrFail()->expected_date,
            'planned_qty' => '100.000', 'received_qty' => '0.000', 'optional_expected_cost' => null, 'proposed_sale_price' => null, 'notes' => null];
    }
}
