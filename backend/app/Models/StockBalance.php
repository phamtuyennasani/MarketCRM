<?php

namespace App\Models;

use Database\Factories\StockBalanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $location_id
 * @property string $lot_id
 * @property string $condition
 * @property string $qty
 * @property int $version
 */
class StockBalance extends CrmModel
{
    /** @use HasFactory<StockBalanceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'version' => 'integer'];
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }
}
