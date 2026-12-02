<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\StockBalance;
use App\Models\StockLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockBalance> */
class StockBalanceFactory extends Factory
{
    public function definition(): array
    {
        return ['location_id' => StockLocation::factory(), 'lot_id' => Lot::factory(), 'condition' => 'SELLABLE', 'qty' => '0.000', 'version' => 1];
    }
}
