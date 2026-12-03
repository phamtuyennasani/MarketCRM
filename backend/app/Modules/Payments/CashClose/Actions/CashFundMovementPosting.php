<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Actions;

use App\Models\CashFundMovement;
use App\Models\User;
use App\Modules\Cash\Actions\PostCashEvent;
use App\Modules\Payments\CashClose\Data\CancelCashFundMovementData;
use App\Modules\Payments\CashClose\Data\ConfirmCashFundMovementData;
use App\Modules\Payments\CashClose\Data\CreateCashFundMovementData;
use App\Modules\Payments\CashClose\Services\CashFundMovementContext;
use App\Modules\Payments\CashClose\Services\CashFundMovementState;
use App\Modules\Payments\CashClose\Sources\CashMovementClaimProof;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use Illuminate\Support\Str;

/** Owns source staging/backlinks in the outer command; the canonical Cash engine owns its one event. */
final class CashFundMovementPosting
{
    public function __construct(private CashMovementClaimProof $claims, private CashFundMovementState $state,
        private PostCashEvent $events, private Clock $clock) {}

    /** @param array<string,mixed> $plan */
    public function create(User $actor, CreateCashFundMovementData $input, CashFundMovementContext $context,
        array $plan, CommandContext $command, string $preview): CashFundMovement
    {
        $claim = $this->claims->current($command, 'mysql');
        $source = CashFundMovement::query()->create(['code' => 'CFM-'.str_replace('-', '', (string) Str::uuid7()),
            'site_id' => $context->cash->site_id, 'cash_session_id' => $context->cash->id, 'shift_id' => $context->shift->id,
            'business_period_id' => $context->shift->business_period_id, 'movement_kind' => 'MID_SHIFT_REMITTANCE', 'destination_type' => 'MANAGER',
            'giver_id' => $actor->id, 'recipient_id' => $input->values['recipient_id'], 'amount' => $input->values['amount'],
            'reason' => $input->values['reason'], 'created_by' => $actor->id, 'create_request_result_id' => $claim->row['id'],
            'status' => 'PENDING_CONFIRMATION', 'version' => 1, 'cash_event_type' => 'MID_SHIFT_REMITTANCE',
            'create_manifest' => ['schema' => 1, 'normalized_payload' => $input->payload(), 'cash' => $context->reservations->body,
                'context' => $context->manifest(), 'plan' => $plan, 'preview_fingerprint' => $preview]]);
        $this->state->assertPosting($source->id, $command);

        return $source;
    }

    /** @param array<string,mixed> $plan */
    public function confirm(User $actor, ConfirmCashFundMovementData $input, CashFundMovementContext $context,
        array $plan, CommandContext $command, string $preview): CashFundMovement
    {
        $claim = $this->claims->current($command, 'mysql');
        $source = CashFundMovement::query()->whereKey($input->values['movement_id'])->lockForUpdate()->firstOrFail();
        Guard::check($context->source !== null && $source->status === 'PENDING_CONFIRMATION' && $source->version === 1
            && $source->recipient_id === $actor->id, 'CASH_MOVEMENT_POSTING_CONTEXT');
        $now = $this->clock->now();
        $source->fill(['status' => 'POSTING', 'actual_amount' => $input->values['actual_amount'],
            'remainder_not_delivered' => $input->values['remainder_not_delivered'], 'confirmed_by' => $actor->id, 'confirmed_at' => $now,
            'finalized_by' => $actor->id, 'finalized_at' => $now, 'finalize_request_result_id' => $claim->row['id'],
            'finalization_reason' => $input->values['reason'], 'cash_signed_amount' => $plan['cash_delta'],
            'cash_balance_before' => $plan['cash_balance_before'], 'cash_balance_after' => $plan['cash_balance_after'],
            'cash_version_before' => $plan['cash_version_before'], 'cash_version_after' => $plan['cash_version_after'],
            'cash_sequence_before' => $plan['cash_sequence_before'], 'cash_sequence_after' => $plan['cash_sequence_after'],
            'finalization_manifest' => ['schema' => 1, 'normalized_payload' => $input->payload(), 'movement_before' => $context->source->body['movement'],
                'cash' => $context->reservations->body, 'context' => $context->manifest(), 'plan' => $plan, 'preview_fingerprint' => $preview]])->save();
        $event = $this->events->postCashFundMovement($actor, $source->id);
        $source->fill(['status' => 'POSTED', 'version' => 2, 'cash_event_id' => $event->id])->save();
        $this->state->assertPosting($source->id, $command);

        return $source;
    }

    /** @param array<string,mixed> $plan */
    public function cancel(User $actor, CancelCashFundMovementData $input, CashFundMovementContext $context,
        array $plan, CommandContext $command): CashFundMovement
    {
        $claim = $this->claims->current($command, 'mysql');
        $source = CashFundMovement::query()->whereKey($input->values['movement_id'])->lockForUpdate()->firstOrFail();
        Guard::check($context->source !== null && $source->status === 'PENDING_CONFIRMATION' && $source->version === 1, 'CASH_MOVEMENT_POSTING_CONTEXT');
        $source->fill(['status' => 'CANCELLED', 'version' => 2, 'cancelled_by' => $actor->id, 'confirmed_not_delivered' => true,
            'finalized_by' => $actor->id, 'finalized_at' => $this->clock->now(), 'finalize_request_result_id' => $claim->row['id'],
            'finalization_reason' => $input->values['reason'], 'finalization_manifest' => ['schema' => 1, 'normalized_payload' => $input->payload(),
                'movement_before' => $context->source->body['movement'], 'plan' => $plan]])->save();
        $this->state->assertPosting($source->id, $command);

        return $source;
    }
}
