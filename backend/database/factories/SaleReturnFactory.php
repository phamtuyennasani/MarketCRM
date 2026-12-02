<?php

namespace Database\Factories;

use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SaleReturn> */
class SaleReturnFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => 'RETURN-'.Str::uuid(), 'sale_id' => Sale::factory(),
            'site_id' => fn (array $a) => Sale::query()->whereKey($a['sale_id'])->firstOrFail()->site_id,
            'shift_id' => fn (array $a) => Sale::query()->whereKey($a['sale_id'])->firstOrFail()->shift_id,
            'business_period_id' => fn (array $a) => Sale::query()->whereKey($a['sale_id'])->firstOrFail()->business_period_id,
            'status' => 'POSTED', 'version' => 1, 'created_by' => User::factory(), 'posted_by' => fn (array $a) => $a['created_by'],
            'posted_at' => app(Clock::class)->now(), 'reason' => 'Nhận hàng trả', 'notes' => null, 'attachment_ids' => [],
            'source_fingerprint' => hash('sha256', 'factory-return-source'), 'total_qty' => '1.000', 'total_original_amount' => '15000',
            'total_effective_amount' => '15000', 'price_reversal_delta' => '0', 'financial_status' => 'PENDING_REVIEW'];
    }
}
