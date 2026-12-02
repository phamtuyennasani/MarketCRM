<?php

namespace Database\Factories;

use App\Models\Shift;
use App\Models\Transfer;
use App\Models\TransferReceipt;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<TransferReceipt> */
class TransferReceiptFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => 'TR-RECEIPT-'.Str::uuid(), 'transfer_id' => Transfer::factory()->dispatched(),
            'site_id' => fn (array $a) => Transfer::query()->whereKey($a['transfer_id'])->firstOrFail()->destination_site_id,
            'shift_id' => fn (array $a) => Shift::query()->where('site_id', $a['site_id'])->where('status', 'OPEN')->value('id') ?? Shift::factory()->create(['site_id' => $a['site_id']])->id,
            'business_period_id' => fn (array $a) => Shift::query()->whereKey($a['shift_id'])->firstOrFail()->business_period_id,
            'status' => 'POSTED', 'version' => 1, 'created_by' => User::factory(), 'posted_by' => fn (array $a) => $a['created_by'],
            'posted_at' => app(Clock::class)->now(), 'receipt_ref' => (string) Str::uuid(), 'inspection_completed' => false,
            'source_fingerprint' => hash('sha256', 'factory-transfer-source'), 'notes' => null,
            'total_declared_qty' => '1.000', 'total_accepted_qty' => '1.000', 'total_excess_qty' => '0.000'];
    }
}
