<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Actions;

use App\Models\PaymentReceipt;
use App\Models\RequestResult;
use App\Models\SettlementCorrection;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Modules\Payments\Corrections\Notifications\CorrectionNotifications;
use App\Modules\Payments\Corrections\Services\CorrectionContexts;
use App\Modules\Payments\Corrections\Services\CorrectionPreparation;
use App\Modules\Payments\Corrections\Services\CorrectionPreviewToken;
use App\Modules\Payments\Corrections\Services\CorrectionResultLookup;
use App\Modules\Payments\Corrections\Services\CorrectionResults;
use App\Modules\Payments\Corrections\Services\EffectiveReceiptState;
use App\Modules\Payments\Corrections\Services\MaterializeCorrectionRoot;
use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Illuminate\Support\Str;

final class CreateSettlementCorrection
{
    public const string OPERATION = CorrectionSourceProof::CREATE;

    public function __construct(private PaymentRuntime $runtime, private Access $access, private CommandRunner $commands,
        private CorrectionContexts $contexts, private CorrectionPreparation $preparation, private CorrectionPreviewToken $tokens,
        private MaterializeCorrectionRoot $roots, private EffectiveReceiptState $effective, private CorrectionResults $results,
        private CorrectionResultLookup $lookup, private AuditWriter $audit, private CorrectionNotifications $notifications, private Clock $clock) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $this->runtime->assertFull();
        $token = $input['preview_token'] ?? null;
        unset($input['preview_token']);
        $request = CorrectionRequestData::from($input);
        $receipt = PaymentReceipt::query()->whereKey($request->values['receipt_id'])->firstOrFail();
        $this->access->authorize($actor, 'payments.view', $receipt->site_id);
        $command = new CommandContext($actor->id, self::OPERATION, $requestKey, $receipt->site_id);

        return $this->commands->run($command, [...$request->payload(), 'preview_token' => $token], function () use ($actor, $request, $token, $command): array {
            $context = $this->contexts->prepare($actor, $request, lock: true, connection: 'mysql');
            if (! is_string($token) || $token === '') {
                throw new DomainError('CORRECTION_PREVIEW_REQUIRED', 'Xem và xác nhận bản tính trước khi gửi yêu cầu sửa.', 422);
            }
            $posting = $context->manifest($actor, $request);
            $this->tokens->confirmContext($token, 'REQUEST', $actor->id, $context->shift->id, $request->payload(), $context->source, $posting);
            $plan = $this->preparation->prepare($actor, $request, $context);
            $this->tokens->confirm($token, 'REQUEST', $actor->id, $context->shift->id, $request->payload(), $context->source, $posting, $plan);
            $root = $this->roots->ensure($context->source);
            $claim = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $command->requestKey)
                ->where('actor_user_id', $actor->id)->where('site_id', $context->site->id)->sole();
            $source = SettlementCorrection::query()->create([
                'code' => 'SC-'.str_replace('-', '', (string) Str::uuid7()), 'root_id' => $root->id,
                'receipt_id' => $context->receipt->id, 'site_id' => $context->site->id, 'kind' => $request->values['kind'],
                'receipt_kind' => $context->receipt->kind, 'sale_id' => $context->receipt->sale_id,
                'source_version' => $context->source->body['source_version'], 'previous_correction_id' => $context->source->body['latest_correction_id'],
                'previous_status' => 'POSTED', 'version' => 1, 'status' => 'PENDING_APPROVAL',
                'original_shift_id' => $context->receipt->shift_id, 'origin_period_id' => $context->receipt->business_period_id,
                'original_cash_session_id' => $context->receipt->cash_session_id, 'expected_shift_id' => $context->shift->id,
                'normalized_requested_changes' => $request->payload(), 'before_manifest' => $context->source->manifest(),
                'before_fingerprint' => $context->source->fingerprint, 'requested_by' => $actor->id, 'requested_at' => $this->clock->now(),
                'request_reason' => $request->values['reason'], 'evidence_refs' => $request->values['evidence_refs'],
                'create_request_result_id' => $claim->id, 'cash_projection_applied' => false,
            ]);
            $this->effective->assertPosting($context->receipt->id, $command);
            $result = $this->results->make($source, self::OPERATION);
            $this->audit->record($command, 'payments.settlement-corrections.requested', after: $result, documentId: $source->id);
            $this->notifications->requested($source);

            return $result;
        }, fn (array $result) => $this->lookup->authorizeResult($actor, $command, $result));
    }
}
