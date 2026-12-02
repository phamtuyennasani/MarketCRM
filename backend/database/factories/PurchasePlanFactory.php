<?php

namespace Database\Factories;

use App\Models\PurchasePlan;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PurchasePlan> */
class PurchasePlanFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => 'PP-'.Str::uuid(), 'supplier_id' => Supplier::factory(), 'site_id' => Site::factory(),
            'expected_date' => app(Clock::class)->now()->format('Y-m-d'), 'status' => 'DRAFT', 'version' => 1,
            'created_by' => User::factory(), 'notes' => null];
    }

    public function sent(): static
    {
        return $this->state(fn () => ['status' => 'SENT', 'sent_by' => User::factory(), 'sent_at' => app(Clock::class)->now()]);
    }
}
