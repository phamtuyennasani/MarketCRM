<?php

namespace Database\Factories;

use App\Models\ShiftCloseSnapshot;
use App\Models\StockCount;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ShiftCloseSnapshot> */
class ShiftCloseSnapshotFactory extends Factory
{
    public function definition(): array
    {
        return [
            'stock_count_id' => StockCount::factory()->posted(),
            'shift_id' => fn (array $a) => StockCount::query()->whereKey($a['stock_count_id'])->firstOrFail()->shift_id,
            'site_id' => fn (array $a) => StockCount::query()->whereKey($a['stock_count_id'])->firstOrFail()->site_id,
            'business_period_id' => fn (array $a) => StockCount::query()->whereKey($a['stock_count_id'])->firstOrFail()->business_period_id,
            'stock_count_version' => fn (array $a) => StockCount::query()->whereKey($a['stock_count_id'])->firstOrFail()->approved_version,
            'closed_by' => User::factory(), 'closed_at' => app(Clock::class)->now(), 'cutoff_at' => app(Clock::class)->now(), 'cost_snapshot_at' => app(Clock::class)->now(),
            'cutoff_total_qty' => '0.000', 'cutoff_sales_qty' => '0.000', 'cutoff_sales_amount' => '0',
            'actual_total_qty' => '0.000', 'new_waste_total_qty' => '0.000', 'adjustment_total_qty' => '0.000',
            'book_rows' => [], 'actual_rows' => [], 'cutoff_totals' => [], 'source_manifest' => [], 'close_event_ids' => [], 'snapshot_fingerprint' => hash('sha256', 'factory-close'), 'version' => 1,
        ];
    }
}
