<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Actions;

use App\Models\RequestResult;
use App\Models\SettlementCorrection;
use App\Models\Site;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Payments\Corrections\Data\CorrectionRejectionData;
use App\Modules\Payments\Corrections\Notifications\CorrectionNotifications;
use App\Modules\Payments\Corrections\Services\CorrectionResultLookup;
use App\Modules\Payments\Corrections\Services\CorrectionResults;
use App\Modules\Payments\Corrections\Services\EffectiveReceiptState;
use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;

/** Rejection changes workflow only; no OPEN shift or financial activation is needed to dismiss an old pending request. */
final class RejectSettlementCorrection
{
    public const string OPERATION = CorrectionSourceProof::REJECT;

    public function __construct(private PaymentRuntime $runtime, private Access $access, private CommandRunner $commands,
        private EffectiveReceiptState $effective, private CorrectionResults $results, private CorrectionResultLookup $lookup,
        private AuditWriter $audit, private CorrectionNotifications $notifications, private Clock $clock) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $this->runtime->assertFull();
        $request = CorrectionRejectionData::from($input);
        $observed = SettlementCorrection::query()->findOrFail($request->values['correction_id']);
        $this->access->authorize($actor, 'payments.view', $observed->site_id);
        $command = new CommandContext($actor->id, self::OPERATION, $requestKey, $observed->site_id);

        return $this->commands->run($command, $request->payload(), function () use ($actor, $request, $observed, $command): array {
            Site::query()->whereKey($observed->site_id)->lockForUpdate()->firstOrFail();
            $this->access->authorize($actor, 'payments.view', $observed->site_id);
            $this->access->authorize($actor, 'payments.correct', $observed->site_id);
            $source = SettlementCorrection::query()->whereKey($observed->id)->lockForUpdate()->firstOrFail();
            if ($source->status !== 'PENDING_APPROVAL' || $source->version !== $request->values['expected_version'] || $source->version >= 4294967295) {
                throw new DomainError('CORRECTION_STATE_INVALID', 'Yêu cầu đã được xử lý hoặc đã đổi phiên bản.');
            }
            $claim = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $command->requestKey)
                ->where('actor_user_id', $actor->id)->where('site_id', $source->site_id)->sole();
            $source->fill(['status' => 'REJECTED', 'version' => $source->version + 1, 'rejected_by' => $actor->id,
                'rejected_at' => $this->clock->now(), 'rejection_reason' => $request->values['reason'], 'reject_request_result_id' => $claim->id])->save();
            $this->effective->assertPosting($source->receipt_id, $command);
            $result = $this->results->make($source, self::OPERATION);
            $this->audit->record($command, 'payments.settlement-corrections.rejected', after: $result, documentId: $source->id);
            $this->notifications->rejected($source);

            return $result;
        }, fn (array $result) => $this->lookup->authorizeResult($actor, $command, $result));
    }
}
