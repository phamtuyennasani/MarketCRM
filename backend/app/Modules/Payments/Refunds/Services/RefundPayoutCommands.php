<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Models\RefundObligation;
use App\Models\RefundPayoutIntent;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Actions\RefundPayoutPosting;
use App\Modules\Payments\Refunds\Data\PayoutCancellationData;
use App\Modules\Payments\Refunds\Data\PayoutConfirmationData;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;

/** One orchestration path for reservation and physical handoff, each its own command. */
final class RefundPayoutCommands
{
    public function __construct(private PaymentRuntime $runtime, private Access $access, private CommandRunner $commands,
        private RefundContexts $contexts, private PrepareRefundPayout $preparation, private RefundPreviewToken $tokens,
        private RefundPayoutPosting $posting, private RefundResultLookup $lookup,
        private RefundTerminalReplay $terminal, private AuditWriter $audit) {}

    /** @return array<string,mixed> */
    public function run(User $actor, string $requestKey, PayoutIntentData|PayoutConfirmationData|PayoutCancellationData $input, mixed $token = null): array
    {
        $this->runtime->assertFull();
        $create = $input instanceof PayoutIntentData;
        $cancel = $input instanceof PayoutCancellationData;
        $operation = $create ? RefundCommandResult::CREATE_INTENT : ($cancel ? RefundCommandResult::CANCEL : RefundCommandResult::POST);
        $observed = $create
            ? RefundObligation::query()->select(['id', 'site_id'])->whereKey($input->values['obligation_id'])->firstOrFail()
            : RefundPayoutIntent::query()->select(['id', 'site_id'])->whereKey($input->values['payout_intent_id'])->firstOrFail();
        $this->access->authorize($actor, 'payments.view', $observed->site_id);
        $command = new CommandContext($actor->id, $operation, $requestKey, $observed->site_id);

        return $this->commands->run($command, $input->payload(), function () use ($actor, $input, $token, $command, $cancel): array {
            if (! $input instanceof PayoutIntentData) {
                $recorded = $this->terminal->find($actor, $input);
                if ($recorded !== null) {
                    $this->audit->record($command, 'payments.refund-payouts.terminal-retry', after: $recorded, documentId: $recorded['document_id']);

                    return $recorded;
                }
            }
            $context = $input instanceof PayoutIntentData
                ? $this->contexts->intent($actor, $input, true, 'mysql')
                : $this->contexts->finalize($actor, $input->values['payout_intent_id'], $cancel, true, 'mysql');
            if ($input instanceof PayoutIntentData) {
                if (! is_string($token) || $token === '') {
                    throw new DomainError('REFUND_PREVIEW_REQUIRED', 'Xem và xác nhận bản tính trước khi dành tiền giao khách.', 422);
                }
                $this->tokens->confirmContext($token, 'INTENT', $actor->id, $context->site->id, $input->values['obligation_id'],
                    $context->shift->id, $input->payload(), $context->source->fingerprint, $context->manifest());
            }
            $prepared = $this->preparation->make($context, $input);
            if ($input instanceof PayoutIntentData) {
                $this->tokens->confirm($token, 'INTENT', $actor->id, $context->site->id, $input->values['obligation_id'],
                    $context->shift->id, $input->payload(), $context->source->fingerprint, $context->manifest(), $prepared['plan']);
                $source = $this->posting->create($actor, $input, $context, $prepared['plan'], $command);
            } elseif ($input instanceof PayoutConfirmationData) {
                $source = $this->posting->post($actor, $input, $context, $prepared['plan'], $command);
            } else {
                $source = $this->posting->cancel($actor, $input, $prepared['plan'], $command);
            }
            $result = RefundCommandResult::fromSourceFacts($source->attributesToArray(), $command->operation);
            $this->audit->record($command, $command->operation, after: $result, documentId: $source->id);

            return $result;
        }, fn (array $result) => $this->lookup->authorizeResult($actor, $command, $result));
    }
}
