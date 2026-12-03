<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $correction_id
 * @property string $root_id
 * @property string $receipt_id
 * @property int $line_no
 * @property string $account_id
 * @property string $customer_id
 * @property string $site_id
 * @property string $posting_shift_id
 * @property string $posting_period_id
 * @property string $kind
 * @property string $signed_amount
 * @property string $balance_before
 * @property string $balance_after
 * @property int $version_before
 * @property int $version_after
 * @property string $sequence_before
 * @property string $sequence_after
 * @property string|null $entry_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SettlementCorrectionAccountEffect extends FinancialRecord
{
    protected $table = 'settlement_correction_account_effects';

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'signed_amount' => 'decimal:0', 'balance_before' => 'decimal:0', 'balance_after' => 'decimal:0', 'version_before' => 'integer', 'version_after' => 'integer', 'sequence_before' => 'string', 'sequence_after' => 'string', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        $this->onlyFinancialChanges(['entry_id']);
        if ($this->getRawOriginal('entry_id') !== null || $this->entry_id === null) {
            throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Chân công nợ chỉ gắn đúng entry một lần.');
        }
    }

    /** @return BelongsTo<SettlementCorrection, $this> */
    public function correction(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrection::class, 'correction_id');
    }

    /** @return BelongsTo<CustomerSiteAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerSiteAccount::class, 'account_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** @return BelongsTo<ReceivableEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(ReceivableEntry::class, 'entry_id');
    }
}
