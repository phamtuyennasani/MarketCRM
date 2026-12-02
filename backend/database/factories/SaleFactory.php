<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Sale> */
class SaleFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => 'SALE-'.Str::uuid(), 'shift_id' => Shift::factory(),
            'site_id' => fn (array $attributes) => Shift::query()->whereKey($attributes['shift_id'])->firstOrFail()->site_id,
            'business_period_id' => fn (array $attributes) => Shift::query()->whereKey($attributes['shift_id'])->firstOrFail()->business_period_id,
            'sale_kind' => 'RETAIL', 'customer_id' => null, 'seller_id' => User::factory(), 'status' => 'POSTED', 'version' => 1,
            'posted_at' => app(Clock::class)->now(), 'total_qty' => '1.000', 'total_amount' => '15000',
            'preview_fingerprint' => hash('sha256', 'factory-sale-preview'), 'notes' => null];
    }

    public function wholesale(): static
    {
        return $this->state(['sale_kind' => 'WHOLESALE', 'customer_id' => Customer::factory()->state(['type' => 'WHOLESALE'])]);
    }
}
