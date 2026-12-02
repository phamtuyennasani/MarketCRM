<?php

namespace Database\Factories;

use App\Models\Site;
use App\Models\StockLocation;
use App\Models\Transfer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockLocation> */
class StockLocationFactory extends Factory
{
    public function definition(): array
    {
        return ['type' => 'SITE', 'site_id' => Site::factory(), 'transfer_id' => null];
    }

    public function transit(): static
    {
        return $this->state(fn (): array => ['type' => 'TRANSIT', 'site_id' => null, 'transfer_id' => Transfer::factory()]);
    }
}
