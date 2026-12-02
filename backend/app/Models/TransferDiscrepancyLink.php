<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransferDiscrepancyLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $transfer_discrepancy_id
 * @property string $type
 * @property string $source_document_id
 * @property string $source_line_id
 * @property string $qty
 */
class TransferDiscrepancyLink extends CrmModel
{
    /** @use HasFactory<TransferDiscrepancyLinkFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['qty' => 'decimal:3'];
    }

    /** @return BelongsTo<TransferDiscrepancy, $this> */
    public function discrepancy(): BelongsTo
    {
        return $this->belongsTo(TransferDiscrepancy::class, 'transfer_discrepancy_id');
    }
}
