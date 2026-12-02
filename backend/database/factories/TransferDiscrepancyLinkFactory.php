<?php

namespace Database\Factories;

use App\Models\TransferDiscrepancy;
use App\Models\TransferDiscrepancyLink;
use App\Models\TransferTransitWaste;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TransferDiscrepancyLink> */
class TransferDiscrepancyLinkFactory extends Factory
{
    public function definition(): array
    {
        return ['transfer_discrepancy_id' => TransferDiscrepancy::factory(), 'type' => 'TRANSIT_WASTE',
            'source_document_id' => fn (array $a) => TransferTransitWaste::factory()->create(['discrepancy_id' => $a['transfer_discrepancy_id']])->id,
            'source_line_id' => fn (array $a) => $a['source_document_id'],
            'qty' => '1.000'];
    }
}
