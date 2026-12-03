<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $source_type
 * @property string $source_id
 * @property string|null $correction_refund_source_id
 * @property string|null $settlement_correction_id
 * @property string|null $return_financial_resolution_id
 * @property string $site_id
 * @property string|null $sale_id
 * @property string|null $customer_id
 * @property string|null $recipient_reference
 * @property string $beneficiary_kind
 * @property string $beneficiary_key
 * @property string $approved_amount
 * @property string $paid_amount
 * @property string $remaining_amount
 * @property string $reserved_amount
 * @property int $version
 * @property string $status
 * @property string $approved_by
 * @property CarbonImmutable $approved_at
 * @property string $request_result_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string|null $receipt_kind
 */
class RefundObligation extends FinancialRecord
{
    protected $table = 'refund_obligations';

    protected function casts(): array
    {
        return ['approved_amount' => 'decimal:0', 'paid_amount' => 'decimal:0', 'remaining_amount' => 'decimal:0', 'reserved_amount' => 'decimal:0', 'version' => 'integer', 'approved_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        $this->onlyFinancialChanges(['paid_amount', 'remaining_amount', 'reserved_amount', 'status', 'version']);
        if ((int) $this->getRawOriginal('version') >= 4294967295 || $this->version !== (int) $this->getRawOriginal('version') + 1) {
            throw new DomainError('REFUND_OBLIGATION_VERSION', 'Mỗi lần dành hoặc xác minh chi phải tăng đúng một phiên bản.');
        }
        $paid = BigInteger::of($this->paid_amount);
        $oldPaid = BigInteger::of((string) $this->getRawOriginal('paid_amount'));
        $remaining = BigInteger::of($this->remaining_amount);
        $oldRemaining = BigInteger::of((string) $this->getRawOriginal('remaining_amount'));
        if ($this->getRawOriginal('status') === 'SETTLED' || $paid->isLessThan($oldPaid) || $remaining->isGreaterThan($oldRemaining)
            || ($paid->isEqualTo($oldPaid) && BigInteger::of($this->reserved_amount)->isEqualTo((string) $this->getRawOriginal('reserved_amount')))) {
            throw new DomainError('REFUND_PROGRESSION_INVALID', 'Không đảo phần đã chi hoặc tạo phiên bản tài chính rỗng.');
        }
    }

    /** @return BelongsTo<SettlementCorrection, $this> */
    public function correction(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrection::class, 'settlement_correction_id');
    }

    /** @return BelongsTo<CorrectionRefundSource, $this> */
    public function refundSource(): BelongsTo
    {
        return $this->belongsTo(CorrectionRefundSource::class, 'correction_refund_source_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    /** @return BelongsTo<ReturnFinancialResolution, $this> */
    public function returnResolution(): BelongsTo
    {
        return $this->belongsTo(ReturnFinancialResolution::class, 'return_financial_resolution_id');
    }
}
