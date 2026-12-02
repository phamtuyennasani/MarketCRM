<?php

namespace Database\Factories;

use App\Models\BusinessPeriod;
use App\Models\User;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<BusinessPeriod> */
class BusinessPeriodFactory extends Factory
{
    public function definition(): array
    {
        $date = fake()->unique()->date('Y-m-d');
        $end = (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');

        return ['code' => 'KY-'.str_replace('-', '', $date).'-'.Str::random(8), 'label' => $date.' → '.$end,
            'start_date' => $date, 'end_date' => $end, 'timezone' => 'Asia/Ho_Chi_Minh', 'status' => 'DRAFT', 'version' => 1,
            'created_by' => User::factory(), 'activated_by' => null, 'activated_at' => null, 'closed_by' => null, 'closed_at' => null];
    }

    public function active(): static
    {
        return $this->state(fn () => ['status' => 'ACTIVE', 'activated_by' => User::factory(), 'activated_at' => app(Clock::class)->now()]);
    }

    public function closing(): static
    {
        return $this->active()->state(['status' => 'CLOSING']);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => 'CANCELLED']);
    }
}
