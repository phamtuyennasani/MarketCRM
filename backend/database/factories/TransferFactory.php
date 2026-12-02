<?php

namespace Database\Factories;

use App\Models\Shift;
use App\Models\Site;
use App\Models\Transfer;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Transfer> */
class TransferFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => 'TRANSFER-'.Str::uuid(), 'source_site_id' => Site::factory(), 'destination_site_id' => Site::factory(),
            'status' => 'DRAFT', 'version' => 1, 'created_by' => User::factory(), 'notes' => null,
            'dispatch_shift_id' => null, 'dispatch_business_period_id' => null, 'dispatched_by' => null, 'dispatched_at' => null, 'dispatched_version' => null,
            'cancelled_by' => null, 'cancelled_at' => null, 'cancellation_reason' => null];
    }

    public function dispatched(): static
    {
        return $this->state(fn () => ['status' => 'IN_TRANSIT', 'version' => 2,
            'dispatch_shift_id' => fn (array $a) => Shift::query()->where('site_id', $a['source_site_id'])->where('status', 'OPEN')->value('id') ?? Shift::factory()->create(['site_id' => $a['source_site_id']])->id,
            'dispatch_business_period_id' => fn (array $a) => Shift::query()->whereKey($a['dispatch_shift_id'])->firstOrFail()->business_period_id,
            'dispatched_by' => fn (array $a) => $a['created_by'], 'dispatched_at' => app(Clock::class)->now(), 'dispatched_version' => 2]);
    }
}
