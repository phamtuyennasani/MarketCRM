<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Actions;

use App\Models\RequestResult;
use App\Models\SettlementCorrection;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Payments\Corrections\Data\CorrectionApprovalData;
use App\Modules\Payments\Corrections\Notifications\CorrectionNotifications;
use App\Modules\Payments\Corrections\Services\CorrectionPreparation;
use App\Modules\Payments\Corrections\Services\CorrectionPreviewToken;
use App\Modules\Payments\Corrections\Services\CorrectionResultLookup;
use App\Modules\Payments\Corrections\Services\CorrectionResults;
use App\Modules\Payments\Corrections\Services\PrepareCorrectionDecision;
use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;

final class ApproveSettlementCorrection
{
    public const string OPERATION = CorrectionSourceProof::APPROVE;

    public function __construct(private PaymentRuntime $runtime, private Access $access, private CommandRunner $commands,
        private PrepareCorrectionDecision $decisions, private CorrectionPreparation $preparation, private CorrectionPreviewToken $tokens,
        private PostSettlementCorrection $posting, private CorrectionResults $results, private CorrectionResultLookup $lookup,
        private AuditWriter $audit, private CorrectionNotifications $notifications) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $this->runtime->assertFull();
        $approval = CorrectionApprovalData::from($input);
        $observed = SettlementCorrection::query()->whereKey($approval->values['correction_id'])->firstOrFail();
        $this->access->authorize($actor, 'payments.view', $observed->site_id);
        $command = new CommandContext($actor->id, self::OPERATION, $requestKey, $observed->site_id);

        return $this->commands->run($command, [...$approval->payload(), 'preview_token' => $approval->previewToken], function () use ($actor, $approval, $command): array {
            ['source' => $source, 'request' => $request, 'context' => $context] = $this->decisions->prepare($actor, $approval, lock: true, connection: 'mysql');
            $token = $approval->previewToken;
            if ($token === null) {
                throw new DomainError('CORRECTION_PREVIEW_REQUIRED', 'Xem lại và xác nhận bản tính duyệt trước khi ghi sửa.', 422);
            }
            $posting = $context->manifest($actor, $request);
            $this->tokens->confirmContext($token, 'APPROVAL', $actor->id, $context->shift->id, $approval->payload(), $context->source, $posting);
            $plan = $this->preparation->prepare($actor, $request, $context, $source->version);
            if ($plan['new_refund'] !== null) {
                $this->access->authorize($actor, 'refund.approve', $source->site_id);
            }
            $fingerprint = $this->tokens->confirm($token, 'APPROVAL', $actor->id, $context->shift->id, $approval->payload(), $context->source, $posting, $plan);
            $claim = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $command->requestKey)
                ->where('actor_user_id', $actor->id)->where('site_id', $source->site_id)->sole();
            $source = $this->posting->post($actor, $source, $request, $context, $plan, $claim->id, $fingerprint, $command);
            $result = $this->results->make($source, self::OPERATION);
            $this->audit->record($command, 'payments.settlement-corrections.posted', after: $result, documentId: $source->id);
            $this->notifications->posted($source);

            return $result;
        }, fn (array $result) => $this->lookup->authorizeResult($actor, $command, $result));
    }
}
