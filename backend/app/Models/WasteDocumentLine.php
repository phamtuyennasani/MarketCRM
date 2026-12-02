<?php

namespace App\Models;

use Database\Factories\WasteDocumentLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $site_id
 * @property string $location_id
 * @property string $lot_id
 * @property string $product_id
 * @property int $line_no
 * @property string $condition
 * @property string|null $notes
 * @property string $waste_document_id
 * @property string $qty
 * @property string $before_qty
 * @property string $after_qty
 * @property string $reason_id
 * @property string|null $sale_return_line_id
 * @property string|null $stock_count_line_id
 */
class WasteDocumentLine extends CrmModel
{
    /** @use HasFactory<WasteDocumentLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'qty' => 'decimal:3', 'before_qty' => 'decimal:3', 'after_qty' => 'decimal:3'];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** @return BelongsTo<WasteDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(WasteDocument::class, 'waste_document_id');
    }

    /** @return BelongsTo<Reason, $this> */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(Reason::class, 'reason_id');
    }

    /** @return BelongsTo<SaleReturnLine, $this> */
    public function saleReturnLine(): BelongsTo
    {
        return $this->belongsTo(SaleReturnLine::class, 'sale_return_line_id');
    }

    /** @return BelongsTo<StockCountLine, $this> */
    public function countLine(): BelongsTo
    {
        return $this->belongsTo(StockCountLine::class, 'stock_count_line_id');
    }
}
