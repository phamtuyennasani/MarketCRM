<?php

namespace Database\Factories;

use App\Models\Shift;
use App\Models\User;
use App\Models\WasteDocument;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<WasteDocument> */
class WasteDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'WASTE-'.Str::uuid(), 'shift_id' => Shift::factory(),
            'site_id' => fn (array $a) => Shift::query()->whereKey($a['shift_id'])->firstOrFail()->site_id,
            'business_period_id' => fn (array $a) => Shift::query()->whereKey($a['shift_id'])->firstOrFail()->business_period_id,
            'created_by' => User::factory(), 'posted_by' => User::factory(), 'posted_at' => app(Clock::class)->now(),
            'status' => 'POSTED', 'version' => 1, 'notes' => null, 'total_qty' => '1.000', 'stock_count_id' => null, 'stock_count_version' => null, 'attachment_ids' => [],
        ];
    }
}
