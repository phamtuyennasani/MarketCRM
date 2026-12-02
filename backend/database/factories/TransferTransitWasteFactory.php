<?php

namespace Database\Factories;

use App\Models\Reason;
use App\Models\Shift;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferTransitWaste;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<TransferTransitWaste> */
class TransferTransitWasteFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => 'TR-WASTE-'.Str::uuid(), 'discrepancy_id' => TransferDiscrepancy::factory(),
            'transfer_id' => fn (array $a) => TransferDiscrepancy::query()->whereKey($a['discrepancy_id'])->firstOrFail()->transfer_id,
            'transfer_line_id' => fn (array $a) => TransferDiscrepancy::query()->whereKey($a['discrepancy_id'])->firstOrFail()->transfer_line_id,
            'lot_id' => fn (array $a) => TransferDiscrepancy::query()->whereKey($a['discrepancy_id'])->firstOrFail()->lot_id,
            'product_id' => fn (array $a) => TransferDiscrepancy::query()->whereKey($a['discrepancy_id'])->firstOrFail()->product_id,
            'responsibility_site_id' => fn (array $a) => Transfer::query()->whereKey($a['transfer_id'])->firstOrFail()->source_site_id,
            'shift_id' => fn (array $a) => Transfer::query()->whereKey($a['transfer_id'])->firstOrFail()->dispatch_shift_id,
            'business_period_id' => fn (array $a) => Shift::query()->whereKey($a['shift_id'])->firstOrFail()->business_period_id,
            'status' => 'POSTED', 'version' => 1, 'created_by' => User::factory(), 'posted_by' => fn (array $a) => $a['created_by'], 'posted_at' => app(Clock::class)->now(),
            'qty' => '1.000', 'reason_id' => Reason::factory()->state(['type' => 'WASTE']), 'source_fingerprint' => hash('sha256', 'factory-transfer-source'), 'notes' => null];
    }
}
