<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\StockCountPhysicalLotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $stock_count_id
 * @property string $site_id
 * @property string $lot_id
 * @property string $excluded_qty
 * @property list<array<string, mixed>> $observation_manifest
 * @property string|null $physical_qty
 * @property bool $separation_confirmed
 */
class StockCountPhysicalLot extends CrmModel
{
    /** @use HasFactory<StockCountPhysicalLotFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['excluded_qty' => 'decimal:3', 'observation_manifest' => 'array', 'physical_qty' => 'decimal:3', 'separation_confirmed' => 'boolean'];
    }

    /** @return BelongsTo<StockCount, $this> */
    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }
}
