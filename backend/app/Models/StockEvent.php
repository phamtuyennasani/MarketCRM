<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\StockEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $type
 * @property string $source_document_type
 * @property string $source_document_id
 * @property string $actor_id
 * @property CarbonImmutable $posted_at
 * @property string $idempotency_key
 */
class StockEvent extends CrmModel
{
    /** @use HasFactory<StockEventFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['posted_at' => 'immutable_datetime'];
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'event_id');
    }
}
