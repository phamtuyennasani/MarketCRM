<?php

namespace App\Models;

use Database\Factories\OpeningBalanceLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $opening_balance_id
 * @property int $line_no
 * @property string $lot_id
 * @property string $condition
 * @property string $qty
 * @property string|null $unit_cost
 * @property string|null $notes
 */
class OpeningBalanceLine extends CrmModel
{
    /** @use HasFactory<OpeningBalanceLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'qty' => 'decimal:3', 'unit_cost' => 'decimal:4'];
    }

    /** @return BelongsTo<OpeningBalance, $this> */
    public function openingBalance(): BelongsTo
    {
        return $this->belongsTo(OpeningBalance::class);
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }
}
