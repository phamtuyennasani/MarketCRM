<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\LotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $lot_code
 * @property string $product_id
 * @property string $origin_type
 * @property string|null $opening_balance_id
 * @property string|null $origin_receipt_line_id
 * @property string|null $supplier_id
 * @property string|null $opening_source_ref
 * @property CarbonImmutable|null $origin_received_at
 * @property CarbonImmutable $fifo_at
 * @property bool $fifo_date_estimated
 * @property string|null $fifo_estimation_reason
 * @property string $original_qty
 * @property CarbonImmutable|null $received_local_date
 * @property string $cost_due_timezone
 * @property int|null $cost_due_days_applied
 * @property CarbonImmutable|null $cost_due_date
 * @property string $cost_status
 * @property string|null $current_cost_version_id
 * @property string|null $current_valuation_run_id
 * @property int $version
 */
class Lot extends CrmModel
{
    /** @use HasFactory<LotFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['origin_received_at' => 'immutable_datetime', 'fifo_at' => 'immutable_datetime', 'fifo_date_estimated' => 'boolean', 'original_qty' => 'decimal:3',
            'received_local_date' => 'immutable_date', 'cost_due_date' => 'immutable_date', 'cost_due_days_applied' => 'integer', 'version' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<OpeningBalance, $this> */
    public function openingBalance(): BelongsTo
    {
        return $this->belongsTo(OpeningBalance::class);
    }

    /** @return BelongsTo<GoodsReceiptLine, $this> */
    public function originReceiptLine(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptLine::class, 'origin_receipt_line_id');
    }

    /** @return HasMany<LotSalePriceSuggestion, $this> */
    public function salePriceSuggestions(): HasMany
    {
        return $this->hasMany(LotSalePriceSuggestion::class);
    }

    /** @return HasMany<LotCostVersion, $this> */
    public function costVersions(): HasMany
    {
        return $this->hasMany(LotCostVersion::class);
    }

    /** @return BelongsTo<LotCostVersion, $this> */
    public function currentCostVersion(): BelongsTo
    {
        return $this->belongsTo(LotCostVersion::class, 'current_cost_version_id');
    }

    /** @return BelongsTo<LotValuationRun, $this> */
    public function currentValuationRun(): BelongsTo
    {
        return $this->belongsTo(LotValuationRun::class, 'current_valuation_run_id');
    }

    /** @return HasMany<StockBalance, $this> */
    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }
}
