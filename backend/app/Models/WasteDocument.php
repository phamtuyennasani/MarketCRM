<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\WasteDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $status
 * @property int $version
 * @property string $created_by
 * @property string $posted_by
 * @property CarbonImmutable $posted_at
 * @property string|null $notes
 * @property string $total_qty
 * @property string|null $stock_count_id
 * @property int|null $stock_count_version
 * @property string|null $sale_return_id
 * @property int|null $sale_return_version
 * @property list<string> $attachment_ids
 */
class WasteDocument extends CrmModel
{
    /** @use HasFactory<WasteDocumentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['total_qty' => 'decimal:3', 'posted_at' => 'immutable_datetime', 'version' => 'integer', 'stock_count_version' => 'integer', 'sale_return_version' => 'integer', 'attachment_ids' => 'array'];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    /** @return BelongsTo<BusinessPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(BusinessPeriod::class, 'business_period_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return BelongsTo<StockCount, $this> */
    public function count(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
    }

    /** @return BelongsTo<SaleReturn, $this> */
    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class, 'sale_return_id');
    }

    /** @return HasMany<WasteDocumentLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(WasteDocumentLine::class, 'waste_document_id');
    }
}
