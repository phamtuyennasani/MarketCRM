<?php

namespace Database\Factories;

use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Site> */
class SiteFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['code' => strtoupper(fake()->unique()->bothify('D-????###')), 'name' => 'Điểm '.fake()->city(), 'location_note' => null, 'is_active' => true, 'opening_status' => 'NOT_READY', 'version' => 1];
    }
}
