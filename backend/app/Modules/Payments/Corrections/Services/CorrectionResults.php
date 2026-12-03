<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Services;

use App\Models\SettlementCorrection;
use App\Modules\Payments\Corrections\Data\CorrectionCommandResult;

/** Minimal historical command DTO; never changes a create result into a later approval result. */
final class CorrectionResults
{
    /** @return array<string,mixed> */
    public function make(SettlementCorrection $source, string $operation): array
    {
        return CorrectionCommandResult::fromSourceFacts(['id' => $source->id, 'receipt_id' => $source->receipt_id,
            'site_id' => $source->site_id, 'kind' => $source->kind, 'source_version' => $source->source_version,
            'result_source_version' => $source->result_source_version,
            'requested_at' => $source->requested_at->utc()->format('Y-m-d H:i:s.u'),
            'approved_at' => $source->approved_at?->utc()->format('Y-m-d H:i:s.u'),
            'rejected_at' => $source->rejected_at?->utc()->format('Y-m-d H:i:s.u')], $operation);
    }
}
