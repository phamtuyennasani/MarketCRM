<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $id
 * @property string $code
 * @property string $site_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $cash_session_id
 * @property string $shift_id
 * @property string $business_period_id
 * @property string $stock_count_id
 * @property string $status
 * @property int $version
 * @property string $cutoff_sequence
 * @property int $cutoff_cash_version
 * @property string $expected_amount
 * @property array<string,mixed> $source_manifest
 * @property array<string,mixed> $receivable_manifest
 * @property string $cutoff_fingerprint
 * @property string|null $counted_amount
 * @property string|null $difference_amount
 * @property list<mixed>|null $denominations
 * @property string|null $reason
 * @property string $created_by
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $cutoff_at
 * @property int|null $approved_version
 * @property string|null $approved_fingerprint
 * @property array<string,mixed>|null $approval_manifest
 * @property string|null $return_reason
 * @property string|null $cancel_reason
 * @property string|null $shift_close_snapshot_id
 * @property string $begin_request_result_id
 * @property string|null $approve_request_result_id
 * @property string|null $close_request_result_id
 * @property string $current_request_result_id
 * @property array<string,mixed> $current_manifest
 * @property string|null $counted_by
 * @property CarbonImmutable|null $counted_at
 * @property string|null $submitted_by
 * @property CarbonImmutable|null $submitted_at
 * @property string|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property string|null $returned_by
 * @property CarbonImmutable|null $returned_at
 * @property string|null $cancelled_by
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $posted_by
 * @property CarbonImmutable|null $posted_at
 */
class CashCount extends FinancialRecord
{
    protected $table = 'cash_counts';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'version' => 'integer',
            'cutoff_sequence' => 'string',
            'cutoff_cash_version' => 'integer',
            'expected_amount' => 'decimal:0',
            'source_manifest' => 'array',
            'receivable_manifest' => 'array',
            'counted_amount' => 'decimal:0',
            'difference_amount' => 'decimal:0',
            'denominations' => 'array',
            'started_at' => 'immutable_datetime',
            'cutoff_at' => 'immutable_datetime',
            'approved_version' => 'integer',
            'approval_manifest' => 'array',
            'current_manifest' => 'array',
            'counted_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'returned_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'posted_at' => 'immutable_datetime',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        $old = $this->getRawOriginal('status');
        $step = $this->version === (int) $this->getRawOriginal('version') + 1;
        $common = ['version', 'current_request_result_id', 'current_manifest'];
        $allowed = null;
        if ($old === 'DRAFT' && $step && in_array($this->status, ['DRAFT', 'SUBMITTED'], true)) {
            $allowed = ['status', 'counted_amount', 'difference_amount', 'denominations', 'reason', 'counted_by', 'counted_at', 'submitted_by', 'submitted_at'];
        } elseif ($old === 'DRAFT' && $step && $this->status === 'CANCELLED') {
            $allowed = ['status', 'cancelled_by', 'cancelled_at', 'cancel_reason'];
        } elseif ($old === 'SUBMITTED' && $step && $this->status === 'DRAFT') {
            $allowed = ['status', 'returned_by', 'returned_at', 'return_reason'];
        } elseif ($old === 'SUBMITTED' && $step && $this->status === 'APPROVED') {
            $allowed = ['status', 'approved_by', 'approved_at', 'approved_version', 'approved_fingerprint', 'approval_manifest', 'approve_request_result_id'];
        } elseif ($old === 'APPROVED' && $this->status === 'POSTING' && $this->version === (int) $this->getRawOriginal('version')) {
            $allowed = ['status', 'close_request_result_id'];
        } elseif ($old === 'POSTING' && $this->status === 'POSTED' && $step) {
            $allowed = ['status', 'posted_by', 'posted_at', 'shift_close_snapshot_id'];
        }
        if ($allowed === null) {
            throw new DomainError('CASH_COUNT_IMMUTABLE', 'Giữ nguyên mốc quỹ và biên bản đã chốt.');
        }
        $this->onlyFinancialChanges([...$common, ...$allowed]);
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<CashSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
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

    /** @return BelongsTo<StockCount, $this> */
    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
    }

    /** @return BelongsTo<ShiftCloseSnapshot, $this> */
    public function closeSnapshot(): BelongsTo
    {
        return $this->belongsTo(ShiftCloseSnapshot::class, 'shift_close_snapshot_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function returner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return HasOne<CashHandover, $this> */
    public function handover(): HasOne
    {
        return $this->hasOne(CashHandover::class, 'source_cash_count_id');
    }
}
