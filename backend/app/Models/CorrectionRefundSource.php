<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $id
 * @property string $correction_id
 * @property string $root_id
 * @property string $receipt_id
 * @property string $site_id
 * @property string $segment_id
 * @property string|null $customer_id
 * @property string|null $recipient_reference
 * @property string $beneficiary_kind
 * @property string $beneficiary_key
 * @property string $amount
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $segment_kind
 */
class CorrectionRefundSource extends FinancialRecord
{
    protected $table = 'correction_refund_sources';

    protected function casts(): array
    {
        return ['amount' => 'decimal:0', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    protected function guardFinancialUpdate(): void
    {
        throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Không sửa lịch sử tài chính; dùng chứng từ nghiệp vụ tiếp theo.');
    }

    /** @return BelongsTo<SettlementCorrection, $this> */
    public function correction(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrection::class, 'correction_id');
    }

    /** @return BelongsTo<SettlementCorrectionRoot, $this> */
    public function root(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrectionRoot::class, 'root_id');
    }

    /** @return BelongsTo<SettlementCorrectionSegment, $this> */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrectionSegment::class, 'segment_id');
    }

    /** @return HasOne<RefundObligation, $this> */
    public function obligation(): HasOne
    {
        return $this->hasOne(RefundObligation::class, 'correction_refund_source_id');
    }
}
