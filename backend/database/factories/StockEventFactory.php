<?php

namespace Database\Factories;

use App\Models\OpeningBalance;
use App\Models\StockEvent;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<StockEvent> */
class StockEventFactory extends Factory
{
    public function definition(): array
    {
        return ['type' => 'OPENING', 'source_document_type' => 'OPENING', 'source_document_id' => OpeningBalance::factory()->posted(),
            'actor_id' => User::factory(), 'posted_at' => app(Clock::class)->now(), 'idempotency_key' => hash('sha256', (string) Str::uuid())];
    }
}
