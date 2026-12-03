<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $customer_id
 * @property string $site_id
 * @property string $origin
 * @property string $observed_financial_state
 * @property string|null $cutover_batch_id
 * @property string|null $activation_epoch_id
 * @property string|null $creation_command_id
 * @property string $created_by
 * @property CarbonImmutable $observed_at
 * @property string $legacy_history_fingerprint
 * @property string $source_note
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class CustomerFinancialProvenance extends FinancialRecord
{
    protected $table = 'customer_financial_provenance';

    protected function casts(): array
    {
        return [
            'observed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Không sửa nguồn hoặc sổ tài chính bất biến.');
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

    /** @return BelongsTo<RequestResult, $this> */
    public function creationCommand(): BelongsTo
    {
        return $this->belongsTo(RequestResult::class, 'creation_command_id');
    }
}
