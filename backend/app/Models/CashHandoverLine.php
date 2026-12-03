<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $site_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $source_cash_session_id
 * @property string $source_shift_id
 * @property string $source_period_id
 * @property string $handover_id
 * @property int $line_no
 * @property int $line_depth
 * @property string|null $parent_line_id
 * @property int|null $parent_line_depth
 * @property string|null $parent_destination_type
 * @property string $destination_type
 * @property string $giver_id
 * @property string $recipient_id
 * @property string $custody_holder_id
 * @property string $amount_sent
 * @property string $accepted_amount
 * @property string $documented_amount
 * @property string $outstanding_amount
 * @property string $status
 * @property int $version
 * @property string $created_by
 * @property string $create_request_result_id
 * @property string $current_request_result_id
 * @property array<string,mixed> $current_manifest
 */
class CashHandoverLine extends FinancialRecord
{
    protected $table = 'cash_handover_lines';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'line_no' => 'integer',
            'line_depth' => 'integer',
            'parent_line_depth' => 'integer',
            'amount_sent' => 'decimal:0',
            'accepted_amount' => 'decimal:0',
            'documented_amount' => 'decimal:0',
            'outstanding_amount' => 'decimal:0',
            'version' => 'integer',
            'current_manifest' => 'array',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        if ($this->version !== (int) $this->getRawOriginal('version') + 1) {
            throw new DomainError('CASH_HANDOVER_LINE_VERSION_REQUIRED', 'Thay đổi dòng bàn giao phải tăng đúng một phiên bản.');
        }
        $this->onlyFinancialChanges(['accepted_amount', 'documented_amount', 'outstanding_amount', 'status', 'version', 'current_request_result_id', 'current_manifest']);
    }

    /** @return BelongsTo<CashHandover, $this> */
    public function handover(): BelongsTo
    {
        return $this->belongsTo(CashHandover::class, 'handover_id');
    }

    /** @return BelongsTo<CashHandoverLine, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(CashHandoverLine::class, 'parent_line_id');
    }

    /** @return BelongsTo<User, $this> */
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'giver_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /** @return BelongsTo<User, $this> */
    public function custodyHolder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'custody_holder_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<CashHandoverLine, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(CashHandoverLine::class, 'parent_line_id');
    }

    /** @return HasMany<CashHandoverReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(CashHandoverReceipt::class, 'handover_line_id');
    }

    /** @return HasMany<CashHandoverResolution, $this> */
    public function resolutions(): HasMany
    {
        return $this->hasMany(CashHandoverResolution::class, 'handover_line_id');
    }
}
