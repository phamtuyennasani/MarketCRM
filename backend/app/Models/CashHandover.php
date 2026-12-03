<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $site_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $source_cash_session_id
 * @property string $source_shift_id
 * @property string $source_period_id
 * @property string $source_cash_count_id
 * @property string $source_count_status
 * @property string $counted_amount
 * @property string $status
 * @property int $version
 * @property string $created_by
 * @property string|null $sent_by
 * @property CarbonImmutable|null $sent_at
 * @property array<string,mixed>|null $sent_manifest
 * @property string|null $sent_fingerprint
 * @property string $create_request_result_id
 * @property string|null $send_request_result_id
 * @property string $current_request_result_id
 * @property array<string,mixed> $current_manifest
 */
class CashHandover extends FinancialRecord
{
    protected $table = 'cash_handovers';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'counted_amount' => 'decimal:0',
            'version' => 'integer',
            'sent_at' => 'immutable_datetime',
            'sent_manifest' => 'array',
            'current_manifest' => 'array',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        if ($this->version !== (int) $this->getRawOriginal('version') + 1) {
            throw new DomainError('CASH_HANDOVER_VERSION_REQUIRED', 'Mỗi thay đổi bàn giao phải tăng đúng một phiên bản.');
        }
        $common = ['version', 'current_request_result_id', 'current_manifest'];
        if ($this->getRawOriginal('status') === 'DRAFT' && in_array($this->status, ['DRAFT', 'SENT'], true)) {
            $this->onlyFinancialChanges([...$common, 'status', 'sent_by', 'sent_at', 'sent_manifest', 'sent_fingerprint', 'send_request_result_id']);

            return;
        }
        if ($this->getRawOriginal('status') === 'SENT' && $this->status === 'SENT') {
            $this->onlyFinancialChanges($common);

            return;
        }
        throw new DomainError('CASH_HANDOVER_IMMUTABLE', 'Không sửa bảng phân chia bàn giao đã gửi.');
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<CashCount, $this> */
    public function cashCount(): BelongsTo
    {
        return $this->belongsTo(CashCount::class, 'source_cash_count_id');
    }

    /** @return BelongsTo<CashSession, $this> */
    public function sourceSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'source_cash_session_id');
    }

    /** @return BelongsTo<Shift, $this> */
    public function sourceShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'source_shift_id');
    }

    /** @return BelongsTo<BusinessPeriod, $this> */
    public function sourcePeriod(): BelongsTo
    {
        return $this->belongsTo(BusinessPeriod::class, 'source_period_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return HasMany<CashHandoverLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(CashHandoverLine::class, 'handover_id');
    }

    /** @return HasMany<CashHandoverReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(CashHandoverReceipt::class, 'handover_id');
    }

    /** @return HasMany<CashHandoverResolution, $this> */
    public function resolutions(): HasMany
    {
        return $this->hasMany(CashHandoverResolution::class, 'handover_id');
    }
}
