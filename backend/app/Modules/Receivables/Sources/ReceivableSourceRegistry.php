<?php

namespace App\Modules\Receivables\Sources;

use App\Models\OpeningReceivable;
use App\Models\ReceivableAdjustment;
use App\Support\Errors\DomainError;
use Illuminate\Database\Eloquent\Model;

/** Only implemented, concrete sources may reach the internal ledger. */
final class ReceivableSourceRegistry
{
    public function source(string $type, string $id, bool $lock = false, ?string $connection = null): OpeningReceivable|ReceivableAdjustment
    {
        /** @var class-string<OpeningReceivable>|class-string<ReceivableAdjustment> $model */
        $model = match ($type) {
            'OPENING_RECEIVABLE' => OpeningReceivable::class,
            'RECEIVABLE_ADJUSTMENT' => ReceivableAdjustment::class,
            default => throw new DomainError('RECEIVABLE_SOURCE_UNSUPPORTED', 'Nguồn công nợ chưa được hỗ trợ.', 409),
        };
        $query = $model::on($connection)->whereKey($id);
        /** @var OpeningReceivable|ReceivableAdjustment $source */
        $source = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();

        return $source;
    }

    /** @return array{entry_type:string,source_leg:string,signed_amount:string,typed_column:string} */
    public function leg(Model $source): array
    {
        return match (true) {
            $source instanceof OpeningReceivable => ['entry_type' => 'OPENING', 'source_leg' => 'OPENING', 'signed_amount' => $source->opening_amount, 'typed_column' => 'opening_receivable_id'],
            $source instanceof ReceivableAdjustment => ['entry_type' => 'ADJUSTMENT', 'source_leg' => 'ADJUSTMENT', 'signed_amount' => $source->signed_amount, 'typed_column' => 'receivable_adjustment_id'],
            default => throw new DomainError('RECEIVABLE_SOURCE_UNSUPPORTED', 'Nguồn công nợ chưa được hỗ trợ.', 409),
        };
    }
}
