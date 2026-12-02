<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransferReceiptLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $transfer_id
 * @property string $transfer_line_id
 * @property string $lot_id
 * @property string $product_id
 * @property int $line_no
 * @property string $transfer_receipt_id
 * @property string $declared_qty
 * @property string $accepted_qty
 * @property string $excess_qty
 * @property string|null $observed_location
 * @property string|null $reason
 */
class TransferReceiptLine extends CrmModel
{
    /** @use HasFactory<TransferReceiptLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'declared_qty' => 'decimal:3', 'accepted_qty' => 'decimal:3', 'excess_qty' => 'decimal:3'];
    }

    /** @return BelongsTo<TransferReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(TransferReceipt::class, 'transfer_receipt_id');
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

    /** @return HasMany<TransferReceiptAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(TransferReceiptAllocation::class, 'transfer_receipt_line_id');
    }
}
