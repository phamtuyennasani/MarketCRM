<?php

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $cash_source_id
 * @property string $site_id
 * @property string $cash_session_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $purpose
 * @property string $amount
 * @property string $status
 * @property string|null $cash_event_id
 * @property string $actor_id
 * @property CarbonImmutable $posted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class CashSourceUse extends FinancialRecord
{
    protected $table = 'cash_source_uses';

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:0',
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
        $this->onlyFinancialChanges(['status', 'cash_event_id']);
    }

    /** @return BelongsTo<CashSource, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(CashSource::class, 'cash_source_id');
    }

    /** @return BelongsTo<CashSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    /** @return BelongsTo<CashEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(CashEvent::class, 'cash_event_id');
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }
}
