<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockCountLine> */
class StockCountLineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'stock_count_id' => StockCount::factory(),
            'site_id' => fn (array $a) => StockCount::query()->whereKey($a['stock_count_id'])->firstOrFail()->site_id,
            'location_id' => fn (array $a) => StockLocation::query()->firstOrCreate(['site_id' => $a['site_id']], ['type' => 'SITE'])->id,
            'lot_id' => Lot::factory(), 'product_id' => fn (array $a) => Lot::query()->whereKey($a['lot_id'])->firstOrFail()->product_id,
            'line_no' => 1, 'condition' => 'SELLABLE', 'book_qty' => '0.000', 'book_balance_id' => null, 'book_balance_version' => null,
            'actual_qty' => null, 'new_waste_qty' => '0.000', 'waste_reason_id' => null, 'adjustment_reason_id' => null, 'verification_note' => null, 'notes' => null,
        ];
    }
}
