<?php

namespace Database\Factories;

use App\Models\BusinessPeriod;
use App\Models\BusinessPeriodSite;
use App\Models\Site;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BusinessPeriodSite> */
class BusinessPeriodSiteFactory extends Factory
{
    public function definition(): array
    {
        return ['business_period_id' => BusinessPeriod::factory(), 'site_id' => Site::factory(), 'participation_status' => 'PARTICIPATING',
            'skip_reason' => null, 'skipped_by' => null, 'skipped_at' => null];
    }

    public function skipped(): static
    {
        return $this->state(fn () => ['participation_status' => 'SKIPPED', 'skip_reason' => 'Nghỉ theo xác nhận thử nghiệm', 'skipped_by' => User::factory(), 'skipped_at' => app(Clock::class)->now()]);
    }
}
