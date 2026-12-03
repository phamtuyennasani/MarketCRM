<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Services;

use App\Models\SettlementCorrectionRoot;
use App\Models\SettlementCorrectionSegment;
use App\Modules\Payments\Corrections\Data\EffectiveReceiptSnapshot;
use App\Support\Errors\DomainError;

/** Caller already holds Site, sorted accounts and receipt/root locks inside CommandRunner. */
final class MaterializeCorrectionRoot
{
    public function ensure(EffectiveReceiptSnapshot $source): SettlementCorrectionRoot
    {
        $body = $source->body;
        $root = SettlementCorrectionRoot::query()->whereKey($body['root_id'])->lockForUpdate()->first();
        if ($root !== null) {
            return $root;
        }
        if ($body['source_version'] !== 1 || $body['latest_correction_id'] !== null) {
            throw new DomainError('CORRECTION_ROOT_MISSING', 'Chuỗi sửa thiếu root đã được kiểm chứng.');
        }
        $root = SettlementCorrectionRoot::query()->create(['id' => $body['root_id'], 'receipt_id' => $body['receipt_id'],
            'site_id' => $body['site_id'], 'source_version' => 1, 'latest_correction_id' => null,
            'manifest_fingerprint' => $source->fingerprint, 'tip_status' => 'POSTED']);
        foreach ($body['segments'] as $anchor) {
            SettlementCorrectionSegment::query()->create($anchor);
        }

        return $root;
    }
}
