<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $site_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $expected_operating_mode
 * @property string $responsible_user_id
 * @property string $state
 * @property string $opening_amount
 * @property string $posted_balance
 * @property string $last_sequence
 * @property int $version
 * @property string|null $opening_event_id
 * @property string $opened_by
 * @property CarbonImmutable $opened_at
 * @property string|null $closed_by
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $opening_event_type
 */
class CashSession extends FinancialRecord
{
    protected $table = 'cash_sessions';

    protected function casts(): array
    {
        return [
            'opening_amount' => 'decimal:0',
            'posted_balance' => 'decimal:0',
            'last_sequence' => 'string',
            'version' => 'integer',
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        if ($this->getRawOriginal('state') === 'CLOSED') {
            throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Phiên quỹ đã đóng chỉ được đọc.');
        }
        $this->onlyFinancialChanges(['state', 'opening_event_id', 'posted_balance', 'last_sequence', 'version', 'closed_by', 'closed_at']);
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    /** @return BelongsTo<BusinessPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(BusinessPeriod::class, 'business_period_id');
    }

    /** @return BelongsTo<CashEvent, $this> */
    public function openingEvent(): BelongsTo
    {
        return $this->belongsTo(CashEvent::class, 'opening_event_id');
    }

    /** @return BelongsTo<User, $this> */
    public function responsibleUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** @return HasMany<CashSourceUse, $this> */
    public function uses(): HasMany
    {
        return $this->hasMany(CashSourceUse::class, 'cash_session_id');
    }

    /** @return HasMany<CashEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(CashEvent::class, 'cash_session_id');
    }
}
