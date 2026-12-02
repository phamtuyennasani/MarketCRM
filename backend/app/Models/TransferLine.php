<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransferLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $transfer_id
 * @property string $lot_id
 * @property string $product_id
 * @property int $line_no
 * @property string $planned_qty
 * @property string|null $dispatched_qty
 */
class TransferLine extends CrmModel
{
    /** @use HasFactory<TransferLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'planned_qty' => 'decimal:3', 'dispatched_qty' => 'decimal:3'];
    }

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class, 'transfer_id');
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

    /** @return HasMany<TransferReceiptLine, $this> */
    public function receiptLines(): HasMany
    {
        return $this->hasMany(TransferReceiptLine::class, 'transfer_line_id');
    }

    /** @return HasMany<TransferDiscrepancy, $this> */
    public function discrepancies(): HasMany
    {
        return $this->hasMany(TransferDiscrepancy::class, 'transfer_line_id');
    }

    /** @return HasMany<TransferTransitWaste, $this> */
    public function transitWastes(): HasMany
    {
        return $this->hasMany(TransferTransitWaste::class, 'transfer_line_id');
    }
}
