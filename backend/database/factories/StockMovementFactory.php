<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockMovement> */
class StockMovementFactory extends Factory
{
    public function definition(): array
    {
        return ['event_id' => StockEvent::factory(), 'event_type' => 'OPENING', 'line_no' => 1,
            'location_id' => StockLocation::factory(), 'site_id' => fn (array $attributes) => StockLocation::query()->whereKey($attributes['location_id'])->firstOrFail()->site_id,
            'location_type' => fn (array $attributes) => StockLocation::query()->whereKey($attributes['location_id'])->firstOrFail()->type,
            'lot_id' => Lot::factory(), 'condition' => 'SELLABLE', 'qty_delta' => '12.350', 'shift_id' => null, 'business_period_id' => null];
    }
}
