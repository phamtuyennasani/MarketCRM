<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\StockCount;
use App\Models\StockCountPhysicalLot;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockCountPhysicalLot> */
class StockCountPhysicalLotFactory extends Factory
{
    public function definition(): array
    {
        return ['stock_count_id' => StockCount::factory(),
            'site_id' => fn (array $a) => StockCount::query()->whereKey($a['stock_count_id'])->firstOrFail()->site_id,
            'lot_id' => Lot::factory(), 'excluded_qty' => '1.000', 'observation_manifest' => [], 'physical_qty' => null, 'separation_confirmed' => false];
    }
}
