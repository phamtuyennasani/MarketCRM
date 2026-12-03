<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $account_id
 * @property string $customer_id
 * @property string $site_id
 * @property string $cutover_batch_id
 * @property CarbonImmutable $cutoff_at
 * @property string $legacy_basis_fingerprint
 * @property string $opening_amount
 * @property string $source_note
 * @property string $status
 * @property string $posted_by
 * @property CarbonImmutable $posted_at
 * @property string|null $request_result_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class OpeningReceivable extends FinancialRecord
{
    protected $table = 'opening_receivables';

    protected function casts(): array
    {
        return [
            'cutoff_at' => 'immutable_datetime',
            'opening_amount' => 'decimal:0',
            'posted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        if ($this->getRawOriginal('status') !== 'POSTING' || $this->status !== 'POSTED') {
            throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Nguồn chỉ được hoàn tất POSTING sang POSTED một lần.');
        }
        $this->onlyFinancialChanges(['status']);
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

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<ReceivableCutoverBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ReceivableCutoverBatch::class, 'cutover_batch_id');
    }

    /** @return HasMany<ReceivableEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(ReceivableEntry::class, 'opening_receivable_id');
    }
}
