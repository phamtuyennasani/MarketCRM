<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\LotSalePriceSuggestion;
use App\Models\Site;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LotSalePriceSuggestion> */
class LotSalePriceSuggestionFactory extends Factory
{
    public function definition(): array
    {
        return ['lot_id' => Lot::factory(), 'site_id' => Site::factory(), 'suggested_price' => '15000.0000', 'version' => 1,
            'effective_at' => app(Clock::class)->now(), 'changed_by' => User::factory()];
    }
}
