<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $receipt_id
 * @property string $receipt_kind
 * @property string $sale_kind_context
 * @property string $kind
 * @property string $amount
 */
class ReceiptComponent extends FinancialRecord
{
    protected $table = 'receipt_components';

    protected function casts(): array
    {
        return ['amount' => 'decimal:0', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    protected function guardFinancialUpdate(): void
    {
        throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Không sửa cấu phần phiếu thu; dùng quyết định điều chỉnh có nguồn.');
    }

    /** @return BelongsTo<PaymentReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PaymentReceipt::class, 'receipt_id');
    }
}
