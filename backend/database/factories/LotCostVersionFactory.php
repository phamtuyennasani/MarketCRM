<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LotCostVersion> */
class LotCostVersionFactory extends Factory
{
    public function definition(): array
    {
        return ['lot_id' => Lot::factory(), 'unit_cost' => '12500.0000', 'version' => 1, 'recorded_by' => User::factory(),
            'recorded_at' => app(Clock::class)->now(), 'reason' => 'Giá xác nhận trong kiểm thử schema'];
    }
}
