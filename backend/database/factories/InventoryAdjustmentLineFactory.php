<?php

namespace Database\Factories;

use App\Models\InventoryAdjustment;
use App\Models\InventoryAdjustmentLine;
use App\Models\Reason;
use App\Models\StockCountLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InventoryAdjustmentLine> */
class InventoryAdjustmentLineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'stock_count_line_id' => StockCountLine::factory(),
            'inventory_adjustment_id' => fn (array $a) => InventoryAdjustment::factory()->create(['stock_count_id' => StockCountLine::query()->whereKey($a['stock_count_line_id'])->firstOrFail()->stock_count_id])->id,
            'site_id' => fn (array $a) => StockCountLine::query()->whereKey($a['stock_count_line_id'])->firstOrFail()->site_id,
            'location_id' => fn (array $a) => StockCountLine::query()->whereKey($a['stock_count_line_id'])->firstOrFail()->location_id,
            'lot_id' => fn (array $a) => StockCountLine::query()->whereKey($a['stock_count_line_id'])->firstOrFail()->lot_id,
            'product_id' => fn (array $a) => StockCountLine::query()->whereKey($a['stock_count_line_id'])->firstOrFail()->product_id,
            'condition' => fn (array $a) => StockCountLine::query()->whereKey($a['stock_count_line_id'])->firstOrFail()->condition,
            'line_no' => 1, 'before_qty' => '1.000', 'qty_delta' => '-1.000', 'after_qty' => '0.000', 'reason_id' => Reason::factory()->state(['type' => 'ADJUSTMENT']), 'verification_note' => null, 'notes' => null,
        ];
    }
}
