<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $root_id
 * @property string|null $correction_id
 * @property string $receipt_id
 * @property string $site_id
 * @property int $revision
 * @property int $line_no
 * @property string|null $parent_segment_id
 * @property int|null $parent_revision
 * @property string $origin_segment_id
 * @property string|null $receipt_component_id
 * @property string $kind
 * @property string $amount
 * @property string|null $customer_id
 * @property string|null $account_id
 * @property string $beneficiary_kind
 * @property string $beneficiary_key
 * @property string|null $recipient_reference
 * @property string|null $correction_refund_source_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $status
 * @property int $origin_revision
 */
class SettlementCorrectionSegment extends FinancialRecord
{
    protected $table = 'settlement_correction_segments';

    protected function casts(): array
    {
        return ['revision' => 'integer', 'line_no' => 'integer', 'parent_revision' => 'integer', 'amount' => 'decimal:0', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime', 'origin_revision' => 'integer'];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        $this->onlyFinancialChanges(['status', 'correction_refund_source_id']);
        if ($this->getRawOriginal('status') !== 'POSTING' || $this->status !== 'POSTED'
            || ($this->getRawOriginal('correction_refund_source_id') !== null && $this->isDirty('correction_refund_source_id'))
            || ($this->kind === 'REFUND_PAYABLE' && $this->correction_refund_source_id === null)) {
            throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Phân bổ chỉ hoàn tất một lần cùng nguồn hoàn đã chứng minh.');
        }
    }

    /** @return BelongsTo<SettlementCorrectionRoot, $this> */
    public function root(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrectionRoot::class, 'root_id');
    }

    /** @return BelongsTo<SettlementCorrection, $this> */
    public function correction(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrection::class, 'correction_id');
    }

    /** @return BelongsTo<SettlementCorrectionSegment, $this> */
    public function parentSegment(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrectionSegment::class, 'parent_segment_id');
    }

    /** @return BelongsTo<SettlementCorrectionSegment, $this> */
    public function originSegment(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrectionSegment::class, 'origin_segment_id');
    }

    /** @return BelongsTo<ReceiptComponent, $this> */
    public function component(): BelongsTo
    {
        return $this->belongsTo(ReceiptComponent::class, 'receipt_component_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** @return BelongsTo<CustomerSiteAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerSiteAccount::class, 'account_id');
    }

    /** @return BelongsTo<CorrectionRefundSource, $this> */
    public function refundSource(): BelongsTo
    {
        return $this->belongsTo(CorrectionRefundSource::class, 'correction_refund_source_id');
    }
}
