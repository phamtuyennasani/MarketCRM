<?php

namespace Database\Factories;

use App\Models\BusinessPeriod;
use App\Models\BusinessPeriodSite;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Shift> */
class ShiftFactory extends Factory
{
    public function definition(): array
    {
        return ['site_id' => Site::factory(), 'business_period_id' => BusinessPeriod::factory(), 'operating_mode' => 'STOCK_ONLY', 'status' => 'OPEN',
            'responsible_user_id' => User::factory(), 'opened_by' => User::factory(), 'opened_at' => app(Clock::class)->now(), 'closed_by' => null, 'closed_at' => null, 'version' => 1];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Shift $shift): void {
            BusinessPeriodSite::query()->firstOrCreate(['business_period_id' => $shift->business_period_id, 'site_id' => $shift->site_id], ['participation_status' => 'PARTICIPATING']);
        });
    }

    public function counting(): static
    {
        return $this->state(['status' => 'COUNTING']);
    }

    public function closed(): static
    {
        return $this->state(fn () => ['status' => 'CLOSED', 'closed_by' => User::factory(), 'closed_at' => app(Clock::class)->now()]);
    }
}
