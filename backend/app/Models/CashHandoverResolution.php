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
 * @property string $resolution_kind
 * @property string $amount
 * @property string $responsible_user_id
 * @property string $reason
 * @property string $evidence_note
 * @property string $actor_id
 * @property CarbonImmutable $decided_at
 * @property string $request_result_id
 * @property int $version
 * @property array<string,mixed> $resolution_manifest
 */
class CashHandoverResolution extends FinancialRecord
{
    protected $table = 'cash_handover_resolutions';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'amount' => 'decimal:0',
            'decided_at' => 'immutable_datetime',
            'version' => 'integer',
            'resolution_manifest' => 'array',
        ];
    }

    protected function guardFinancialUpdate(): void
    {
        throw new DomainError('CASH_HANDOVER_RESOLUTION_IMMUTABLE', 'Không sửa biên bản trách nhiệm; lập chứng từ liên kết mới.');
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

    /** @return BelongsTo<User, $this> */
    public function responsibleUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
