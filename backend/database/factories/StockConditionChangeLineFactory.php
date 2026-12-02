<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\StockConditionChange;
use App\Models\StockConditionChangeLine;
use App\Models\StockLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockConditionChangeLine> */
class StockConditionChangeLineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'stock_condition_change_id' => StockConditionChange::factory(),
            'site_id' => fn (array $a) => StockConditionChange::query()->whereKey($a['stock_condition_change_id'])->firstOrFail()->site_id,
            'location_id' => fn (array $a) => StockLocation::query()->firstOrCreate(['site_id' => $a['site_id']], ['type' => 'SITE'])->id,
            'lot_id' => Lot::factory(), 'product_id' => fn (array $a) => Lot::query()->whereKey($a['lot_id'])->firstOrFail()->product_id,
            'line_no' => 1, 'qty' => '1.000', 'from_before_qty' => '1.000', 'from_after_qty' => '0.000', 'to_before_qty' => '0.000', 'to_after_qty' => '1.000', 'notes' => null,
        ];
    }
}
