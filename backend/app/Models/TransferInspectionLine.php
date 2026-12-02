<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransferInspectionLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $transfer_id
 * @property string $transfer_line_id
 * @property string $lot_id
 * @property string $product_id
 * @property int $line_no
 * @property string $transfer_inspection_id
 * @property string $transit_qty
 * @property string $free_qty
 * @property string $accepted_qty
 * @property string $represented_short_qty
 * @property string $short_qty
 * @property array<string, mixed> $source_manifest
 */
class TransferInspectionLine extends CrmModel
{
    /** @use HasFactory<TransferInspectionLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'transit_qty' => 'decimal:3', 'free_qty' => 'decimal:3', 'accepted_qty' => 'decimal:3', 'represented_short_qty' => 'decimal:3', 'short_qty' => 'decimal:3', 'source_manifest' => 'array'];
    }

    /** @return BelongsTo<TransferInspection, $this> */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(TransferInspection::class, 'transfer_inspection_id');
    }

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class, 'transfer_id');
    }

    /** @return BelongsTo<TransferLine, $this> */
    public function transferLine(): BelongsTo
    {
        return $this->belongsTo(TransferLine::class, 'transfer_line_id');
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
}
