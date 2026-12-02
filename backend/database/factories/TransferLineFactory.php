<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\Transfer;
use App\Models\TransferLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TransferLine> */
class TransferLineFactory extends Factory
{
    public function definition(): array
    {
        return ['transfer_id' => Transfer::factory()->dispatched(), 'lot_id' => Lot::factory(),
            'product_id' => fn (array $a) => Lot::query()->whereKey($a['lot_id'])->firstOrFail()->product_id,
            'line_no' => 1, 'planned_qty' => '20.000', 'dispatched_qty' => '20.000'];
    }
}
