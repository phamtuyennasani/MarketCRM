<?php

namespace Database\Factories;

use App\Models\InventoryAdjustment;
use App\Models\StockCount;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<InventoryAdjustment> */
class InventoryAdjustmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'ADJ-'.Str::uuid(), 'stock_count_id' => StockCount::factory()->approved(),
            'shift_id' => fn (array $a) => StockCount::query()->whereKey($a['stock_count_id'])->firstOrFail()->shift_id,
            'site_id' => fn (array $a) => StockCount::query()->whereKey($a['stock_count_id'])->firstOrFail()->site_id,
            'business_period_id' => fn (array $a) => StockCount::query()->whereKey($a['stock_count_id'])->firstOrFail()->business_period_id,
            'stock_count_version' => fn (array $a) => StockCount::query()->whereKey($a['stock_count_id'])->firstOrFail()->version,
            'created_by' => User::factory(), 'posted_by' => User::factory(), 'posted_at' => app(Clock::class)->now(),
            'status' => 'POSTED', 'version' => 1, 'total_qty_delta' => '0.000', 'notes' => null,
        ];
    }
}
