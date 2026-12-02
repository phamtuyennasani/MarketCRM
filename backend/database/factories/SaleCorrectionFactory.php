<?php

namespace Database\Factories;

use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\User;
use App\Support\Clock\Clock;
use App\Support\Decimal\Money;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SaleCorrection> */
class SaleCorrectionFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => 'CORRECTION-'.Str::uuid(), 'sale_id' => Sale::factory(),
            'site_id' => fn (array $a) => Sale::query()->whereKey($a['sale_id'])->firstOrFail()->site_id,
            'shift_id' => fn (array $a) => Sale::query()->whereKey($a['sale_id'])->firstOrFail()->shift_id,
            'business_period_id' => fn (array $a) => Sale::query()->whereKey($a['sale_id'])->firstOrFail()->business_period_id,
            'type' => 'VOID', 'status' => 'POSTED', 'version' => 1, 'created_by' => User::factory(), 'posted_by' => fn (array $a) => $a['created_by'],
            'posted_at' => app(Clock::class)->now(), 'approved_by' => null, 'approved_at' => null,
            'reason' => 'Đảo đơn nhập sai', 'notes' => null, 'groups_snapshot' => [], 'confirmed_not_delivered' => true,
            'source_fingerprint' => hash('sha256', 'factory-correction-source'),
            'affected_qty' => fn (array $a) => Sale::query()->whereKey($a['sale_id'])->firstOrFail()->total_qty,
            'base_void_amount' => fn (array $a) => Sale::query()->whereKey($a['sale_id'])->firstOrFail()->total_amount,
            'effective_void_amount' => fn (array $a) => $a['base_void_amount'], 'linked_void_delta' => '0',
            'total_revenue_delta' => fn (array $a) => Money::of($a['effective_void_amount'])->negated()->toString()];
    }

    public function price(): static
    {
        return $this->state(['type' => 'PRICE', 'reason' => 'Điều chỉnh giá phần còn lại', 'approved_by' => User::factory(),
            'approved_at' => app(Clock::class)->now(), 'confirmed_not_delivered' => null, 'base_void_amount' => null,
            'effective_void_amount' => null, 'linked_void_delta' => null, 'total_revenue_delta' => '0']);
    }
}
