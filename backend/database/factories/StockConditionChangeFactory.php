<?php

namespace Database\Factories;

use App\Models\Shift;
use App\Models\StockConditionChange;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<StockConditionChange> */
class StockConditionChangeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'COND-'.Str::uuid(), 'shift_id' => Shift::factory(),
            'site_id' => fn (array $a) => Shift::query()->whereKey($a['shift_id'])->firstOrFail()->site_id,
            'business_period_id' => fn (array $a) => Shift::query()->whereKey($a['shift_id'])->firstOrFail()->business_period_id,
            'created_by' => User::factory(), 'posted_by' => User::factory(), 'posted_at' => app(Clock::class)->now(),
            'status' => 'POSTED', 'version' => 1, 'notes' => null, 'from_condition' => 'SELLABLE', 'to_condition' => 'HOLD', 'reason' => 'Kiểm tra chất lượng', 'total_qty' => '1.000', 'attachment_ids' => [],
        ];
    }
}
