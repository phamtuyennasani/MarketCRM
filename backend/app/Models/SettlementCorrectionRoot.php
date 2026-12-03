<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $receipt_id
 * @property string $site_id
 * @property int $source_version
 * @property string|null $latest_correction_id
 * @property string $manifest_fingerprint
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $tip_status
 */
class SettlementCorrectionRoot extends FinancialRecord
{
    protected $table = 'settlement_correction_roots';

    protected function casts(): array
    {
        return ['source_version' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    protected function guardFinancialUpdate(): void
    {
        parent::guardFinancialUpdate();
        $this->onlyFinancialChanges(['source_version', 'latest_correction_id', 'manifest_fingerprint']);
        if ($this->getRawOriginal('source_version') >= 4294967295 || $this->source_version !== $this->getRawOriginal('source_version') + 1
            || $this->latest_correction_id === null || ! $this->isDirty('latest_correction_id')) {
            throw new DomainError('CORRECTION_SOURCE_VERSION_CONFLICT', 'Root chỉ nối đúng một revision đã được duyệt.');
        }
    }

    /** @return BelongsTo<PaymentReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PaymentReceipt::class, 'receipt_id');
    }

    /** @return BelongsTo<SettlementCorrection, $this> */
    public function latestCorrection(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrection::class, 'latest_correction_id');
    }

    /** @return HasMany<SettlementCorrection, $this> */
    public function corrections(): HasMany
    {
        return $this->hasMany(SettlementCorrection::class, 'root_id');
    }

    /** @return HasMany<SettlementCorrectionSegment, $this> */
    public function segments(): HasMany
    {
        return $this->hasMany(SettlementCorrectionSegment::class, 'root_id');
    }
}
