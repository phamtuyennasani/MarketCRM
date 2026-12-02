<?php

namespace Database\Factories;

use App\Models\OpeningBalance;
use App\Models\Site;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<OpeningBalance> */
class OpeningBalanceFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => 'OPEN-'.Str::uuid(), 'site_id' => Site::factory(), 'opening_at' => app(Clock::class)->now(), 'status' => 'DRAFT',
            'total_qty' => '0.000', 'counted_total_qty' => null, 'count_confirmed' => false, 'draft_lines' => null, 'notes' => null,
            'created_by' => User::factory(), 'posted_by' => null, 'posted_at' => null, 'version' => 1];
    }

    public function posted(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'POSTED', 'counted_total_qty' => $attributes['total_qty'], 'count_confirmed' => true, 'posted_by' => User::factory(), 'posted_at' => app(Clock::class)->now()]);
    }
}
