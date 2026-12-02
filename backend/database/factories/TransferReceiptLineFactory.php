<?php

namespace Database\Factories;

use App\Models\TransferLine;
use App\Models\TransferReceipt;
use App\Models\TransferReceiptLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TransferReceiptLine> */
class TransferReceiptLineFactory extends Factory
{
    public function definition(): array
    {
        return ['transfer_line_id' => TransferLine::factory(),
            'transfer_id' => fn (array $a) => TransferLine::query()->whereKey($a['transfer_line_id'])->firstOrFail()->transfer_id,
            'transfer_receipt_id' => fn (array $a) => TransferReceipt::factory()->create(['transfer_id' => $a['transfer_id']])->id,
            'lot_id' => fn (array $a) => TransferLine::query()->whereKey($a['transfer_line_id'])->firstOrFail()->lot_id,
            'product_id' => fn (array $a) => TransferLine::query()->whereKey($a['transfer_line_id'])->firstOrFail()->product_id,
            'line_no' => 1, 'declared_qty' => '1.000', 'accepted_qty' => '1.000', 'excess_qty' => '0.000', 'observed_location' => null, 'reason' => null];
    }

    public function excess(): static
    {
        return $this->state(['declared_qty' => '2.000', 'accepted_qty' => '1.000', 'excess_qty' => '1.000', 'observed_location' => 'Khu giữ riêng tại điểm nhận', 'reason' => 'Cần xác minh phần cân thừa']);
    }
}
