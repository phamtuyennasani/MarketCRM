<?php

namespace Database\Factories;

use App\Models\TransferReceiptAllocation;
use App\Models\TransferReceiptLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TransferReceiptAllocation> */
class TransferReceiptAllocationFactory extends Factory
{
    public function definition(): array
    {
        return ['transfer_receipt_line_id' => TransferReceiptLine::factory(), 'line_no' => 1, 'condition' => 'SELLABLE', 'qty' => '1.000'];
    }
}
