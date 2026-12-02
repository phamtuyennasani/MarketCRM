<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Lot> */
class LotFactory extends Factory
{
    public function definition(): array
    {
        return ['lot_code' => 'LOT-'.Str::uuid(),
            'product_id' => fn () => Product::query()->create(['code' => 'P-'.Str::uuid(), 'name' => 'Sản phẩm thử schema', 'unit' => 'kg', 'is_active' => true, 'version' => 1])->id,
            'origin_type' => 'OPENING', 'opening_balance_id' => OpeningBalance::factory()->posted(), 'origin_receipt_line_id' => null,
            'supplier_id' => null, 'opening_source_ref' => null, 'origin_received_at' => null, 'fifo_at' => app(Clock::class)->now(),
            'fifo_date_estimated' => true, 'fifo_estimation_reason' => 'Không biết ngày nhập gốc; xác nhận mốc tồn đầu',
            'original_qty' => '0.000', 'received_local_date' => null, 'cost_due_timezone' => 'Asia/Ho_Chi_Minh',
            'cost_due_days_applied' => null, 'cost_due_date' => null, 'cost_status' => 'PENDING', 'current_cost_version_id' => null, 'version' => 1];
    }
}
