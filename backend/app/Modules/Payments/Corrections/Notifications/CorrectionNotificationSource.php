<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Notifications;

use App\Models\RequestResult;
use App\Models\SettlementCorrection;
use App\Models\SettlementCorrectionPosting;
use App\Models\SettlementCorrectionRoot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Notification identity proof; money/chain proof remains owned by the correction services. */
final class CorrectionNotificationSource
{
    /** @param array<string,mixed> $sourceRef
     * @param  list<string>|null  $siteIds
     */
    public static function read(string $type, array $sourceRef, ?array $siteIds = null, bool $pendingClaim = false): ?SettlementCorrection
    {
        if (config('crm.schema_profile') !== 'full' || count($sourceRef) !== 2
            || ! is_string($sourceRef['id'] ?? null) || ! Str::isUuid($sourceRef['id'])
            || ($sourceRef['version'] ?? null) !== ($type === CorrectionNotifications::REQUESTED ? 1 : 2)) {
            return null;
        }
        $source = SettlementCorrection::query()->find($sourceRef['id']);
        if ($source === null || ($siteIds !== null && $siteIds !== [$source->site_id])
            || ! (($source->status === 'PENDING_APPROVAL' && $source->version === 1)
                || (in_array($source->status, ['POSTED', 'REJECTED'], true) && $source->version === 2))) {
            return null;
        }
        $root = SettlementCorrectionRoot::query()->whereKey($source->root_id)->where('receipt_id', $source->receipt_id)
            ->where('site_id', $source->site_id)->first();
        if ($root === null || $root->source_version < $source->source_version) {
            return null;
        }
        if ($source->status === 'POSTED' && ($source->result_source_version !== $source->source_version + 1
            || $root->source_version < $source->result_source_version
            || ! SettlementCorrectionPosting::query()->where('correction_id', $source->id)->where('root_id', $root->id)
                ->where('receipt_id', $source->receipt_id)->where('site_id', $source->site_id)
                ->where('source_version', $source->source_version)->where('result_source_version', $source->result_source_version)
                ->where('correction_status', 'POSTED')->exists())) {
            return null;
        }
        $creating = $pendingClaim && $type === CorrectionNotifications::REQUESTED && $source->status === 'PENDING_APPROVAL';
        if (! self::claim($source, $source->create_request_result_id, 'create', $source->requested_by, $creating)) {
            return null;
        }
        if ($type === CorrectionNotifications::REQUESTED) {
            return $source;
        }
        if ($type === CorrectionNotifications::POSTED && $source->status === 'POSTED' && $source->approved_by !== null
            && self::claim($source, $source->approve_request_result_id, 'approve', $source->approved_by, $pendingClaim)) {
            return $source;
        }
        if ($type === CorrectionNotifications::REJECTED && $source->status === 'REJECTED' && $source->rejected_by !== null
            && self::claim($source, $source->reject_request_result_id, 'reject', $source->rejected_by, $pendingClaim)) {
            return $source;
        }

        return null;
    }

    private static function claim(SettlementCorrection $source, ?string $id, string $transition, string $actorId, bool $pending): bool
    {
        if ($id === null) {
            return false;
        }
        $claim = RequestResult::query()->find($id);
        if ($claim === null || $claim->operation !== 'payments.settlement-corrections.'.$transition
            || $claim->site_id !== $source->site_id || $claim->actor_user_id !== $actorId) {
            return false;
        }
        if ($claim->posted_at === null) {
            return $pending && DB::transactionLevel() > 0 && $claim->result_reference === null && $claim->result_payload === null;
        }

        return $claim->result_reference === $source->id && ($claim->result_payload['document_id'] ?? null) === $source->id
            && ($claim->result_payload['site_id'] ?? null) === $source->site_id;
    }
}
