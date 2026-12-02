<?php

namespace Database\Factories;

use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\StockLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SaleReturnLine> */
class SaleReturnLineFactory extends Factory
{
    public function definition(): array
    {
        return ['sale_item_id' => SaleItem::factory(),
            'sale_id' => fn (array $a) => SaleItem::query()->whereKey($a['sale_item_id'])->firstOrFail()->sale_id,
            'sale_return_id' => fn (array $a) => SaleReturn::factory()->create(['sale_id' => $a['sale_id']])->id,
            'site_id' => fn (array $a) => SaleReturn::query()->whereKey($a['sale_return_id'])->firstOrFail()->site_id,
            'location_id' => fn (array $a) => StockLocation::query()->firstOrCreate(['site_id' => $a['site_id']], ['type' => 'SITE'])->id,
            'lot_id' => fn (array $a) => SaleItem::query()->whereKey($a['sale_item_id'])->firstOrFail()->lot_id,
            'product_id' => fn (array $a) => SaleItem::query()->whereKey($a['sale_item_id'])->firstOrFail()->product_id,
            'line_no' => 1, 'disposition' => 'SELLABLE', 'condition' => 'SELLABLE', 'qty' => '1.000',
            'original_returned_qty_before' => '0.000', 'original_returned_qty_after' => '1.000', 'price_basis_id' => null,
            'basis_consumed_before' => '0.000', 'basis_consumed_after' => '1.000', 'allocated_return_amount' => '15000',
            'effective_return_amount' => '15000', 'linked_revenue_delta' => '0', 'waste_reason_id' => null, 'notes' => null];
    }
}
