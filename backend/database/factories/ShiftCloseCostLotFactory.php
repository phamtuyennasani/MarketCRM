<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\ShiftCloseCostLot;
use App\Models\ShiftCloseSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ShiftCloseCostLot> */
class ShiftCloseCostLotFactory extends Factory
{
    public function definition(): array
    {
        return [
            'shift_close_snapshot_id' => ShiftCloseSnapshot::factory(), 'lot_id' => Lot::factory(),
            'cost_status' => 'PENDING', 'cost_version_id' => null, 'cost_version_number' => null, 'cost_recorded_at' => null,
        ];
    }
}
