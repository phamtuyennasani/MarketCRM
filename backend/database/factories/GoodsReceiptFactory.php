<?php

namespace Database\Factories;

use App\Models\GoodsReceipt;
use App\Models\PurchasePlan;
use App\Models\Shift;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<GoodsReceipt> */
class GoodsReceiptFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => 'GR-'.Str::uuid(), 'purchase_plan_id' => PurchasePlan::factory()->sent(),
            'site_id' => fn (array $attributes) => PurchasePlan::query()->whereKey($attributes['purchase_plan_id'])->firstOrFail()->site_id,
            'shift_id' => fn (array $attributes) => Shift::factory()->create(['site_id' => $attributes['site_id']])->id,
            'business_period_id' => fn (array $attributes) => Shift::query()->whereKey($attributes['shift_id'])->firstOrFail()->business_period_id,
            'received_by' => User::factory(), 'received_at' => app(Clock::class)->now(), 'posted_at' => app(Clock::class)->now(),
            'status' => 'POSTED', 'plan_version_before' => 1, 'version' => 1, 'total_qty' => '1.000', 'has_discrepancy' => false, 'notes' => null];
    }
}
