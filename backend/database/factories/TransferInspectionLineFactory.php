<?php

namespace Database\Factories;

use App\Models\TransferInspection;
use App\Models\TransferInspectionLine;
use App\Models\TransferLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TransferInspectionLine> */
class TransferInspectionLineFactory extends Factory
{
    public function definition(): array
    {
        return ['transfer_line_id' => TransferLine::factory(),
            'transfer_id' => fn (array $a) => TransferLine::query()->whereKey($a['transfer_line_id'])->firstOrFail()->transfer_id,
            'transfer_inspection_id' => fn (array $a) => TransferInspection::factory()->create(['transfer_id' => $a['transfer_id']])->id,
            'lot_id' => fn (array $a) => TransferLine::query()->whereKey($a['transfer_line_id'])->firstOrFail()->lot_id,
            'product_id' => fn (array $a) => TransferLine::query()->whereKey($a['transfer_line_id'])->firstOrFail()->product_id,
            'line_no' => 1, 'transit_qty' => '1.000', 'free_qty' => '1.000', 'accepted_qty' => '19.000', 'represented_short_qty' => '0.000', 'short_qty' => '1.000', 'source_manifest' => []];
    }
}
