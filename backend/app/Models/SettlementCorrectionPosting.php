<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $correction_id
 * @property string $root_id
 * @property string $receipt_id
 * @property string $site_id
 * @property int $source_version
 * @property int $result_source_version
 * @property CarbonImmutable $posted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property string $correction_status
 */
class SettlementCorrectionPosting extends FinancialRecord
{
    protected $table = 'settlement_correction_postings';

    protected function casts(): array
    {
        return ['source_version' => 'integer', 'result_source_version' => 'integer', 'posted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    protected function guardFinancialUpdate(): void
    {
        throw new DomainError('FINANCIAL_HISTORY_IMMUTABLE', 'Không sửa lịch sử tài chính; dùng chứng từ nghiệp vụ tiếp theo.');
    }

    /** @return BelongsTo<SettlementCorrection, $this> */
    public function correction(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrection::class, 'correction_id');
    }

    /** @return BelongsTo<SettlementCorrectionRoot, $this> */
    public function root(): BelongsTo
    {
        return $this->belongsTo(SettlementCorrectionRoot::class, 'root_id');
    }
}
