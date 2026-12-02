<?php

namespace Database\Factories;

use App\Models\Shift;
use App\Models\StockCount;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<StockCount> */
class StockCountFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'COUNT-'.Str::uuid(), 'shift_id' => Shift::factory(),
            'site_id' => fn (array $a) => Shift::query()->whereKey($a['shift_id'])->firstOrFail()->site_id,
            'business_period_id' => fn (array $a) => Shift::query()->whereKey($a['shift_id'])->firstOrFail()->business_period_id,
            'created_by' => User::factory(), 'status' => 'DRAFT', 'version' => 1,
            'started_at' => app(Clock::class)->now(), 'cutoff_at' => app(Clock::class)->now(),
            'source_manifest' => [], 'cutoff_totals' => [], 'attachment_ids' => [],
            'cutoff_total_qty' => '0.000', 'cutoff_sales_qty' => '0.000', 'cutoff_sales_amount' => '0',
            'cutoff_fingerprint' => hash('sha256', 'factory-count-cutoff'), 'notes' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(['status' => 'APPROVED', 'version' => 3, 'submitted_by' => User::factory(), 'submitted_at' => app(Clock::class)->now(), 'approved_by' => User::factory(), 'approved_at' => app(Clock::class)->now(), 'approved_version' => 3, 'approved_fingerprint' => hash('sha256', 'factory-count-approval')]);
    }

    public function posted(): static
    {
        return $this->approved()->state(['status' => 'POSTED', 'version' => 4, 'posting_by' => User::factory(), 'posting_at' => app(Clock::class)->now(), 'posted_by' => User::factory(), 'posted_at' => app(Clock::class)->now()]);
    }
}
