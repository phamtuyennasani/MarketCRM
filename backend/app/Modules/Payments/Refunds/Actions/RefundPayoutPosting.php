<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Actions;

use App\Models\RefundObligation;
use App\Models\RefundPayout;
use App\Models\RefundPayoutIntent;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Cash\Actions\PostCashEvent;
use App\Modules\Payments\Refunds\Data\PayoutCancellationData;
use App\Modules\Payments\Refunds\Data\PayoutConfirmationData;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Services\RefundContext;
use App\Modules\Payments\Refunds\Services\RefundObligationState;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RefundPayoutPosting
{
    public function __construct(private Clock $clock, private PostCashEvent $events, private RefundObligationState $state) {}

    /** @param array<string,mixed> $plan */
    public function create(User $actor, PayoutIntentData $input, RefundContext $context, array $plan, CommandContext $command): RefundPayoutIntent
    {
        $claim = $this->claim($command);
        $obligation = RefundObligation::query()->whereKey($input->values['obligation_id'])->lockForUpdate()->firstOrFail();
        $intent = RefundPayoutIntent::query()->create([
            'code' => 'RPI-'.str_replace('-', '', (string) Str::uuid7()), 'obligation_id' => $obligation->id,
            'site_id' => $context->site->id, 'cash_session_id' => $context->cash->id,
            'shift_id' => $context->shift->id, 'business_period_id' => $context->shift->business_period_id,
            'cashier_id' => $actor->id, 'created_by' => $actor->id, 'create_request_result_id' => $claim->id,
            'beneficiary_kind' => $obligation->beneficiary_kind, 'beneficiary_key' => $obligation->beneficiary_key,
            'recipient_reference' => $obligation->recipient_reference, 'delivery_reference' => $input->values['delivery_reference'],
            'amount' => $input->values['amount'], 'created_reserved_before' => $obligation->reserved_amount,
            'created_reserved_after' => $plan['reserved_amount_after'], 'created_obligation_version_before' => $obligation->version,
            'created_obligation_version_after' => $plan['obligation_version_after'], 'status' => 'PENDING_CONFIRMATION', 'version' => 1,
        ]);
        $this->project($obligation, $plan);
        $this->state->assertPosting($obligation->id, $command);

        return $intent;
    }

    /** @param array<string,mixed> $plan */
    public function post(User $actor, PayoutConfirmationData $input, RefundContext $context, array $plan, CommandContext $command): RefundPayout
    {
        $claim = $this->claim($command);
        $intent = RefundPayoutIntent::query()->whereKey($input->values['payout_intent_id'])->lockForUpdate()->firstOrFail();
        $obligation = RefundObligation::query()->whereKey($intent->obligation_id)->lockForUpdate()->firstOrFail();
        if ($intent->cashier_id !== $actor->id || $intent->delivery_reference !== $input->values['delivery_reference']
            || $intent->obligation_id !== $input->values['obligation_id']) {
            throw new DomainError('REFUND_DELIVERY_MISMATCH', 'Người thực chi, nghĩa vụ hoặc mã giao tiền không khớp lần đã dành.', 409);
        }
        Guard::check($intent->status === 'PENDING_CONFIRMATION' && $plan['replay'] === false, 'REFUND_POSTING_PHASE');
        $now = $this->clock->now();
        $payout = RefundPayout::query()->create([
            'code' => 'RP-'.str_replace('-', '', (string) Str::uuid7()), 'obligation_id' => $obligation->id,
            'payout_intent_id' => $intent->id, 'site_id' => $intent->site_id, 'cash_session_id' => $intent->cash_session_id,
            'shift_id' => $intent->shift_id, 'business_period_id' => $intent->business_period_id, 'cashier_id' => $actor->id,
            'request_result_id' => $claim->id, 'status' => 'POSTING', 'method' => 'CASH', 'cash_event_type' => 'REFUND_PAYOUT',
            'beneficiary_kind' => $intent->beneficiary_kind, 'beneficiary_key' => $intent->beneficiary_key,
            'recipient_reference' => $intent->recipient_reference, 'delivery_reference' => $intent->delivery_reference,
            'intent_amount' => $intent->amount, 'amount' => $input->values['amount'], 'cash_signed_amount' => $plan['cash_delta'],
            'paid_before' => $obligation->paid_amount, 'paid_after' => $plan['paid_amount_after'],
            'remaining_before' => $obligation->remaining_amount, 'remaining_after' => $plan['remaining_amount_after'],
            'reserved_before' => $obligation->reserved_amount, 'reserved_after' => $plan['reserved_amount_after'],
            'obligation_version_before' => $obligation->version, 'obligation_version_after' => $plan['obligation_version_after'],
            'cash_balance_before' => $context->cash->posted_balance, 'cash_balance_after' => $plan['cash_balance_after'],
            'cash_version_before' => $context->cash->version, 'cash_version_after' => $plan['cash_version_after'],
            'cash_sequence_before' => $context->cash->last_sequence, 'cash_sequence_after' => $plan['cash_sequence_after'],
            'remainder_not_delivered' => $input->values['remainder_not_delivered'], 'remainder_reason' => $input->values['remainder_reason'], 'paid_at' => $now,
        ]);
        $event = $this->events->postRefundPayout($actor, $payout->id);
        $payout->fill(['status' => 'POSTED', 'cash_event_id' => $event->id, 'posted_at' => $now])->save();
        $intent->fill(['status' => 'POSTED', 'version' => $plan['intent_version_after'], 'payout_id' => $payout->id,
            'finalized_by' => $actor->id, 'finalize_request_result_id' => $claim->id, 'finalized_at' => $now,
            'finalized_obligation_version_before' => $obligation->version, 'finalized_obligation_version_after' => $plan['obligation_version_after'],
            'finalized_reserved_before' => $obligation->reserved_amount, 'finalized_reserved_after' => $plan['reserved_amount_after']])->save();
        $this->project($obligation, $plan);
        $this->state->assertPosting($obligation->id, $command);

        return $payout;
    }

    /** @param array<string,mixed> $plan */
    public function cancel(User $actor, PayoutCancellationData $input, array $plan, CommandContext $command): RefundPayoutIntent
    {
        $claim = $this->claim($command);
        $intent = RefundPayoutIntent::query()->whereKey($input->values['payout_intent_id'])->lockForUpdate()->firstOrFail();
        $obligation = RefundObligation::query()->whereKey($intent->obligation_id)->lockForUpdate()->firstOrFail();
        Guard::check($intent->status === 'PENDING_CONFIRMATION' && $plan['replay'] === false, 'REFUND_POSTING_PHASE');
        $intent->fill(['status' => 'CANCELLED', 'version' => $plan['intent_version_after'], 'cancelled_by' => $actor->id,
            'finalized_by' => $actor->id, 'finalize_request_result_id' => $claim->id, 'finalized_at' => $this->clock->now(),
            'finalized_obligation_version_before' => $obligation->version, 'finalized_obligation_version_after' => $plan['obligation_version_after'],
            'finalized_reserved_before' => $obligation->reserved_amount, 'finalized_reserved_after' => $plan['reserved_amount_after'],
            'confirmed_not_delivered' => true, 'finalization_reason' => $input->values['reason']])->save();
        $this->project($obligation, $plan);
        $this->state->assertPosting($obligation->id, $command);

        return $intent;
    }

    /** @param array<string,mixed> $plan */
    private function project(RefundObligation $obligation, array $plan): void
    {
        $obligation->fill(['paid_amount' => $plan['paid_amount_after'], 'remaining_amount' => $plan['remaining_amount_after'],
            'reserved_amount' => $plan['reserved_amount_after'], 'version' => $plan['obligation_version_after'], 'status' => $plan['status_after']])->save();
    }

    private function claim(CommandContext $command): RequestResult
    {
        Guard::check(DB::transactionLevel() > 0, 'REFUND_POSTING_CONTEXT');
        $claim = RequestResult::query()->where('operation', $command->operation)->where('request_key', $command->requestKey)
            ->where('actor_user_id', $command->actorUserId)->where('site_id', $command->siteId)->sole();
        Guard::check($claim->posted_at === null && $claim->result_payload === null && $claim->result_reference === null, 'REFUND_POSTING_CLAIM');

        return $claim;
    }
}
