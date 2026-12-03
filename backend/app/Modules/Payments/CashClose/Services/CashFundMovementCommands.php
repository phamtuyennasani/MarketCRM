<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashFundMovement;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Actions\CashFundMovementPosting;
use App\Modules\Payments\CashClose\Data\CancelCashFundMovementData;
use App\Modules\Payments\CashClose\Data\CashFundMovementResult as Results;
use App\Modules\Payments\CashClose\Data\ConfirmCashFundMovementData;
use App\Modules\Payments\CashClose\Data\CreateCashFundMovementData;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;

final class CashFundMovementCommands
{
    public function __construct(private PaymentRuntime $runtime, private CashFundMovementContexts $contexts,
        private CashFundMovementPlan $plans, private CashMovementPreviewToken $tokens, private CashFundMovementPosting $posting,
        private CashFundMovementResultLookup $lookup, private CommandRunner $commands, private ReadSnapshot $snapshots, private AuditWriter $audit) {}

    /** @return array<string,mixed> */
    public function preview(User $actor, CreateCashFundMovementData|ConfirmCashFundMovementData $input): array
    {
        $this->runtime->assertFull();

        return $this->snapshots->run(function () use ($actor, $input): array {
            $context = $this->contexts->prepare($actor, $input);
            $plan = $this->plan($context, $input);
            $create = $input instanceof CreateCashFundMovementData;
            $document = $create ? $context->cash->id : $input->values['movement_id'];
            if ($input instanceof CreateCashFundMovementData) {
                $giverId = $actor->id;
                $recipientId = $input->values['recipient_id'];
                $amount = $input->values['amount'];
            } else {
                Guard::check($context->source !== null, 'CASH_MOVEMENT_SOURCE_MISSING');
                $giverId = $context->source->body['movement']['giver_id'];
                $recipientId = $context->source->body['movement']['recipient_id'];
                $amount = $context->source->body['movement']['amount'];
            }
            $token = $this->tokens->issue($create ? 'MOVEMENT_CREATE' : 'MOVEMENT_CONFIRM', $actor->id, $context->cash->site_id,
                $document, $context->shift->id, $input->payload(), $context->reservations->fingerprint, $context->manifest(), $plan);

            return ['schema' => 1, 'operation' => $create ? Results::CREATE : Results::CONFIRM,
                'movement_id' => $create ? null : $document, 'site_id' => $context->cash->site_id, 'expected_shift_id' => $context->shift->id,
                'expected_version' => $create ? null : $input->values['expected_version'],
                'giver_id' => $giverId, 'recipient_id' => $recipientId, 'amount' => $amount,
                'actual_amount' => $create ? null : $input->values['actual_amount'],
                'remainder_not_delivered' => $create ? false : $input->values['remainder_not_delivered'], ...$token];
        });
    }

    /** @return array<string,mixed> */
    public function run(User $actor, string $key, CreateCashFundMovementData|ConfirmCashFundMovementData|CancelCashFundMovementData $input,
        mixed $token = null): array
    {
        $this->runtime->assertFull();
        if ($input instanceof CreateCashFundMovementData) {
            $source = null;
            $site = $input->values['site_id'];
        } else {
            $source = CashFundMovement::query()->whereKey($input->values['movement_id'])->firstOrFail();
            $site = $source->site_id;
        }
        $this->lookup->authorize($actor, $site, $source);
        $operation = $input instanceof CreateCashFundMovementData ? Results::CREATE : ($input instanceof ConfirmCashFundMovementData ? Results::CONFIRM : Results::CANCEL);
        $command = new CommandContext($actor->id, $operation, $key, $site);

        return $this->commands->run($command, $input->payload(), function () use ($actor, $input, $token, $command): array {
            $context = $this->contexts->prepare($actor, $input, true, 'mysql');
            $plan = $this->plan($context, $input);
            $preview = null;
            if (! $input instanceof CancelCashFundMovementData) {
                $create = $input instanceof CreateCashFundMovementData;
                $preview = $this->tokens->confirm($token, $create ? 'MOVEMENT_CREATE' : 'MOVEMENT_CONFIRM', $actor->id,
                    $context->cash->site_id, $create ? $context->cash->id : $input->values['movement_id'], $context->shift->id,
                    $input->payload(), $context->reservations->fingerprint, $context->manifest(), $plan);
            }
            $source = match (true) {
                $input instanceof CreateCashFundMovementData => $this->posting->create($actor, $input, $context, $plan, $command, $preview),
                $input instanceof ConfirmCashFundMovementData => $this->posting->confirm($actor, $input, $context, $plan, $command, $preview),
                default => $this->posting->cancel($actor, $input, $context, $plan, $command),
            };
            $result = Results::fromSourceFacts($source->attributesToArray(), $command->operation);
            $this->audit->record($command, $command->operation, after: $result, documentId: $source->id);

            return $result;
        }, fn (array $result) => $this->lookup->authorizeResult($actor, $command, $result));
    }

    /** @return array<string,mixed> */
    private function plan(CashFundMovementContext $context, CreateCashFundMovementData|ConfirmCashFundMovementData|CancelCashFundMovementData $input): array
    {
        if ($input instanceof CreateCashFundMovementData) {
            return $this->plans->create($context->reservations, $input);
        }
        Guard::check($context->source !== null, 'CASH_MOVEMENT_SOURCE_MISSING');

        return $input instanceof ConfirmCashFundMovementData
            ? $this->plans->confirm($context->reservations, $context->source->body['movement'], $input)
            : $this->plans->cancel($context->source->body['movement'], $input);
    }
}
