<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $code
 * @property string $site_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $source_cash_session_id
 * @property string $source_shift_id
 * @property string $source_period_id
 * @property string $handover_id
 * @property string $handover_line_id
 * @property string $destination_type
 * @property string $giver_id
 * @property string $receiver_id
 * @property string $confirmed_by
 * @property string $accepted_amount
 * @property CarbonImmutable $confirmed_at
 * @property string $evidence_note
 * @property bool $same_keeper_recount
 * @property string $status
 * @property int $version
 * @property string|null $cash_source_id
 * @property string $request_result_id
 * @property array<string,mixed> $receipt_manifest
 */
class CashHandoverReceipt extends FinancialRecord
{
    protected $table = 'cash_handover_receipts';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'accepted_amount' => 'decimal:0',
            'confirmed_at' => 'immutable_datetime',
            'same_keeper_recount' => 'boolean',
            'version' => 'integer',
            'receipt_manifest' => 'array',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        if ($this->getRawOriginal('status') === 'POSTING' && $this->status === 'POSTED' && $this->version === 1) {
            $this->onlyFinancialChanges(['status', 'cash_source_id']);

            return;
        }
        throw new DomainError('CASH_HANDOVER_RECEIPT_IMMUTABLE', 'Không sửa chứng từ thực nhận đã xác nhận.');
    }

    /** @return BelongsTo<CashHandover, $this> */
    public function handover(): BelongsTo
    {
        return $this->belongsTo(CashHandover::class, 'handover_id');
    }

    /** @return BelongsTo<CashHandoverLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(CashHandoverLine::class, 'handover_line_id');
    }

    /** @return BelongsTo<CashSession, $this> */
    public function sourceSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'source_cash_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'giver_id');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** @return BelongsTo<CashSource, $this> */
    public function cashSource(): BelongsTo
    {
        return $this->belongsTo(CashSource::class, 'cash_source_id');
    }
}
