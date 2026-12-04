<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $admin_stock_adjustment_id
 * @property string $site_id
 * @property int $line_no
 * @property string $lot_id
 * @property string $product_id
 * @property string $condition
 * @property string $qty_before
 * @property string $qty_delta
 * @property string $qty_after
 * @property int $lot_balance_version_before
 * @property string|null $source_basis
 * @property string|null $notes
 */
class AdminStockAdjustmentLine extends CrmModel
{
    protected $table = 'admin_stock_adjustment_lines';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'qty_before' => 'decimal:3',
            'qty_delta' => 'decimal:3',
            'qty_after' => 'decimal:3',
            'lot_balance_version_before' => 'integer',
        ];
    }

    /** @return BelongsTo<AdminStockAdjustment, $this> */
    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(AdminStockAdjustment::class, 'admin_stock_adjustment_id');
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
