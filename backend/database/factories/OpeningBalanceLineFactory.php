<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\OpeningBalanceLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OpeningBalanceLine> */
class OpeningBalanceLineFactory extends Factory
{
    public function definition(): array
    {
        return ['lot_id' => Lot::factory(), 'opening_balance_id' => fn (array $attributes) => Lot::query()->whereKey($attributes['lot_id'])->firstOrFail()->opening_balance_id,
            'line_no' => 1, 'condition' => 'SELLABLE', 'qty' => '12.350', 'unit_cost' => null, 'notes' => null];
    }
}
