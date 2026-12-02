<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransferReceiptAllocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $transfer_receipt_line_id
 * @property int $line_no
 * @property string $condition
 * @property string $qty
 */
class TransferReceiptAllocation extends CrmModel
{
    /** @use HasFactory<TransferReceiptAllocationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'qty' => 'decimal:3'];
    }

    /** @return BelongsTo<TransferReceiptLine, $this> */
    public function receiptLine(): BelongsTo
    {
        return $this->belongsTo(TransferReceiptLine::class, 'transfer_receipt_line_id');
    }
}
