<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $site_id
 * @property string $code
 * @property string $source_kind
 * @property string $confirmed_amount
 * @property string|null $giver_id
 * @property string $receiver_id
 * @property string $confirmed_by
 * @property CarbonImmutable $confirmed_at
 * @property string $evidence_note
 * @property string $status
 * @property int $version
 * @property string|null $intended_shift_id
 * @property string|null $intended_business_period_id
 * @property string|null $request_result_id
 * @property string|null $handover_receipt_id
 * @property string|null $handover_destination_type
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class CashSource extends FinancialRecord
{
    protected $table = 'cash_sources';

    protected function casts(): array
    {
        return [
            'confirmed_amount' => 'decimal:0',
            'confirmed_at' => 'immutable_datetime',
            'version' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Không sửa nguồn hoặc sổ tài chính bất biến.');
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }

    /** @return BelongsTo<User, $this> */
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'giver_id');
    }

    /** @return BelongsTo<CashHandoverReceipt, $this> */
    public function handoverReceipt(): BelongsTo
    {
        return $this->belongsTo(CashHandoverReceipt::class, 'handover_receipt_id');
    }

    /** @return BelongsTo<Shift, $this> */
    public function intendedShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'intended_shift_id');
    }

    /** @return HasMany<CashSourceUse, $this> */
    public function uses(): HasMany
    {
        return $this->hasMany(CashSourceUse::class, 'cash_source_id');
    }
}
