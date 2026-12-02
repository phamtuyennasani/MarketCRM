<?php

namespace Database\Factories;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\PurchasePlanLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GoodsReceiptLine> */
class GoodsReceiptLineFactory extends Factory
{
    public function definition(): array
    {
        return ['goods_receipt_id' => GoodsReceipt::factory(),
            'purchase_plan_id' => fn (array $attributes) => GoodsReceipt::query()->whereKey($attributes['goods_receipt_id'])->firstOrFail()->purchase_plan_id,
            'purchase_plan_line_id' => fn (array $attributes) => PurchasePlanLine::factory()->create(['purchase_plan_id' => $attributes['purchase_plan_id']])->id,
            'product_id' => fn (array $attributes) => PurchasePlanLine::query()->whereKey($attributes['purchase_plan_line_id'])->firstOrFail()->product_id,
            'line_no' => 1, 'condition' => 'SELLABLE', 'accepted_qty' => '1.000', 'remaining_before_qty' => '100.000',
            'over_received_qty' => '0.000', 'discrepancy_note' => null];
    }
}
