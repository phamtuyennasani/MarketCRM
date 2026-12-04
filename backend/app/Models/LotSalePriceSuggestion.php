<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\LotSalePriceSuggestionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $lot_id
 * @property string $site_id
 * @property string $suggested_price
 * @property int $version
 * @property CarbonImmutable $effective_at
 * @property string $changed_by
 * @property string|null $reason
 */
class LotSalePriceSuggestion extends CrmModel
{
    /** @use HasFactory<LotSalePriceSuggestionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['suggested_price' => 'decimal:4', 'effective_at' => 'immutable_datetime', 'version' => 'integer'];
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
