<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\Reason;
use App\Models\StockLocation;
use App\Models\WasteDocument;
use App\Models\WasteDocumentLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WasteDocumentLine> */
class WasteDocumentLineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'waste_document_id' => WasteDocument::factory(),
            'site_id' => fn (array $a) => WasteDocument::query()->whereKey($a['waste_document_id'])->firstOrFail()->site_id,
            'location_id' => fn (array $a) => StockLocation::query()->firstOrCreate(['site_id' => $a['site_id']], ['type' => 'SITE'])->id,
            'lot_id' => Lot::factory(), 'product_id' => fn (array $a) => Lot::query()->whereKey($a['lot_id'])->firstOrFail()->product_id,
            'line_no' => 1, 'condition' => 'SELLABLE', 'qty' => '1.000', 'before_qty' => '1.000', 'after_qty' => '0.000', 'reason_id' => Reason::factory()->state(['type' => 'WASTE']), 'stock_count_line_id' => null, 'notes' => null,
        ];
    }
}
