<?php

namespace Database\Factories;

use App\Models\Shift;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferInspectionLine;
use App\Models\TransferReceiptLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TransferDiscrepancy> */
class TransferDiscrepancyFactory extends Factory
{
    public function definition(): array
    {
        return ['transfer_inspection_line_id' => TransferInspectionLine::factory(), 'transfer_receipt_line_id' => null, 'type' => 'SHORT',
            'transfer_id' => fn (array $a) => $this->source($a)->transfer_id,
            'transfer_line_id' => fn (array $a) => $this->source($a)->transfer_line_id,
            'lot_id' => fn (array $a) => $this->source($a)->lot_id,
            'product_id' => fn (array $a) => $this->source($a)->product_id,
            'destination_site_id' => fn (array $a) => Transfer::query()->whereKey($a['transfer_id'])->firstOrFail()->destination_site_id,
            'shift_id' => fn (array $a) => $this->sourceShiftId($a),
            'business_period_id' => fn (array $a) => Shift::query()->whereKey($a['shift_id'])->firstOrFail()->business_period_id,
            'line_no' => 1, 'declared_qty' => '1.000', 'unresolved_qty' => '1.000', 'status' => 'OPEN', 'observed_location' => null,
            'reason' => 'Kiểm xong còn thiếu hàng', 'created_by' => User::factory(), 'version' => 1];
    }

    public function excess(): static
    {
        return $this->state(['transfer_inspection_line_id' => null, 'transfer_receipt_line_id' => TransferReceiptLine::factory()->excess(),
            'type' => 'EXCESS', 'observed_location' => 'Khu giữ riêng tại điểm nhận', 'reason' => 'Phần cân thừa chờ xác minh']);
    }

    /** @param array<string, mixed> $attributes */
    private function sourceShiftId(array $attributes): string
    {
        $source = $this->source($attributes);

        return $source instanceof TransferReceiptLine ? $source->receipt->shift_id : $source->inspection->shift_id;
    }

    /** @param array<string, mixed> $attributes */
    private function source(array $attributes): TransferReceiptLine|TransferInspectionLine
    {
        return $attributes['type'] === 'EXCESS'
            ? TransferReceiptLine::query()->whereKey($attributes['transfer_receipt_line_id'])->firstOrFail()
            : TransferInspectionLine::query()->whereKey($attributes['transfer_inspection_line_id'])->firstOrFail();
    }
}
