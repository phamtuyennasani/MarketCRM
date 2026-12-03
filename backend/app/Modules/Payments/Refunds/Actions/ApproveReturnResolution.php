<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Actions;

use App\Models\RefundObligation;
use App\Models\ReturnFinancialResolution;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Notifications\RefundNotifications;
use App\Modules\Payments\Refunds\Services\PrepareReturnResolutionFacts;
use App\Modules\Payments\Refunds\Services\RefundCalculations;
use App\Modules\Payments\Refunds\Services\RefundContexts;
use App\Modules\Payments\Refunds\Services\RefundPreviewToken;
use App\Modules\Payments\Refunds\Services\RefundResultLookup;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;

final class ApproveReturnResolution
{
    public const string OPERATION = RefundCommandResult::APPROVE;

    public function __construct(private PaymentRuntime $runtime, private Access $access, private CommandRunner $commands,
        private RefundContexts $contexts, private PrepareReturnResolutionFacts $facts, private RefundCalculations $calculations,
        private RefundPreviewToken $tokens, private ReturnResolutionPosting $posting, private RefundResultLookup $lookup,
        private AuditWriter $audit, private RefundNotifications $notifications) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $this->runtime->assertFull();
        $token = $input['preview_token'] ?? null;
        unset($input['preview_token']);
        $request = ReturnApprovalData::from($input);
        $observed = ReturnFinancialResolution::query()->select(['id', 'site_id'])->whereKey($request->values['resolution_id'])->firstOrFail();
        $this->access->authorize($actor, 'payments.view', $observed->site_id);
        $command = new CommandContext($actor->id, self::OPERATION, $requestKey, $observed->site_id);

        return $this->commands->run($command, $request->payload(), function () use ($actor, $request, $token, $command): array {
            $context = $this->contexts->approval($actor, $request, true, 'mysql');
            Guard::check($context->source instanceof ReturnResolutionSnapshot, 'REFUND_POSTING_CONTEXT');
            if (! is_string($token) || $token === '') {
                throw new DomainError('REFUND_PREVIEW_REQUIRED', 'Xem và xác nhận bản tính trước khi duyệt hoàn tiền.', 422);
            }
            $manifest = $context->manifest();
            $this->tokens->confirmContext($token, 'APPROVAL', $actor->id, $context->site->id, $request->values['resolution_id'],
                $context->shift->id, $request->payload(), $context->source->fingerprint, $manifest);
            $facts = $this->facts->make($context->source, $request, 'mysql', true);
            $plan = $this->calculations->resolution($facts);
            $fingerprint = $this->tokens->confirm($token, 'APPROVAL', $actor->id, $context->site->id, $request->values['resolution_id'],
                $context->shift->id, $request->payload(), $context->source->fingerprint, $manifest, $plan);
            $source = $this->posting->approve($actor, $request, $context, $facts, $plan, $fingerprint, $command);
            $result = RefundCommandResult::fromSourceFacts($source->attributesToArray(), self::OPERATION);
            $this->audit->record($command, 'payments.return-resolutions.approved', after: $result, documentId: $source->id);
            $this->notifications->approved($source, $command);
            if ($source->refund_obligation_id !== null) {
                $this->notifications->available(RefundObligation::query()->findOrFail($source->refund_obligation_id), $command);
            }

            return $result;
        }, fn (array $result) => $this->lookup->authorizeResult($actor, $command, $result));
    }
}
