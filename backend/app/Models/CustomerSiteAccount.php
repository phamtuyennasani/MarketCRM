<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $customer_id
 * @property string $site_id
 * @property string $balance
 * @property int $version
 * @property string $last_sequence
 * @property string $initialization_status
 * @property string|null $initialization_origin
 * @property string|null $initialized_by
 * @property CarbonImmutable|null $initialized_at
 * @property string|null $cutover_batch_id
 * @property string|null $opening_receivable_id
 * @property string|null $native_provenance_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string|null $native_activation_epoch_id
 * @property string|null $native_provenance_origin
 */
class CustomerSiteAccount extends FinancialRecord
{
    protected $table = 'customer_site_accounts';

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:0',
            'version' => 'integer',
            'last_sequence' => 'string',
            'initialized_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        if ($this->getRawOriginal('initialization_status') === 'READY') {
            $this->onlyFinancialChanges(['balance', 'version', 'last_sequence']);
        }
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

    /** @return BelongsTo<OpeningReceivable, $this> */
    public function openingReceivable(): BelongsTo
    {
        return $this->belongsTo(OpeningReceivable::class, 'opening_receivable_id');
    }

    /** @return BelongsTo<CustomerFinancialProvenance, $this> */
    public function nativeProvenance(): BelongsTo
    {
        return $this->belongsTo(CustomerFinancialProvenance::class, 'native_provenance_id');
    }

    /** @return HasMany<ReceivableEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(ReceivableEntry::class, 'account_id');
    }
}
