<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Services;

use App\Models\SettlementCorrection;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\Corrections\Data\CorrectionApprovalData;
use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Support\Errors\DomainError;

final class PrepareCorrectionDecision
{
    public function __construct(private Access $access, private CorrectionContexts $contexts) {}

    /** @return array{source:SettlementCorrection,request:CorrectionRequestData,context:CorrectionContext} */
    public function prepare(User $actor, CorrectionApprovalData $approval, bool $lock = false, string $connection = 'mysql_report'): array
    {
        $data = $approval->values;
        $source = SettlementCorrection::on($connection)->whereKey($data['correction_id'])->firstOrFail();
        $this->access->authorize($actor, 'payments.view', $source->site_id);
        $this->access->authorize($actor, 'payments.correct', $source->site_id);
        $request = CorrectionRequestData::from($source->normalized_requested_changes);
        $context = $this->contexts->prepare($actor, $request, $lock, $connection, $data['expected_shift_id']);
        if ($lock) {
            $source = SettlementCorrection::on($connection)->whereKey($source->id)->lockForUpdate()->firstOrFail();
        }
        if ($source->status !== 'PENDING_APPROVAL' || $source->version !== $data['expected_version']) {
            throw new DomainError('CORRECTION_STATE_INVALID', 'Yêu cầu đã được xử lý hoặc đã đổi phiên bản.');
        }
        if ($source->source_version !== $data['expected_source_version'] || $source->before_fingerprint !== $context->source->fingerprint
            || $source->receipt_id !== $context->receipt->id || $source->site_id !== $context->site->id) {
            throw new DomainError('CORRECTION_SOURCE_VERSION_CONFLICT', 'Yêu cầu không còn dựa trên nguồn đang hiệu lực. Lập yêu cầu mới sau khi xem lại.');
        }

        return ['source' => $source, 'request' => $request, 'context' => $context];
    }
}
