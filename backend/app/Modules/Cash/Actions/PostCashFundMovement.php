<?php

declare(strict_types=1);

namespace App\Modules\Cash\Actions;

use App\Models\CashEvent;
use App\Models\CashFundMovement;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Cash\CashLocks;
use App\Modules\Identity\Access;
use App\Modules\Payments\CashClose\Data\CashFundMovementResult;
use App\Modules\Payments\CashClose\Data\ConfirmCashFundMovementData;
use App\Modules\Payments\CashClose\Services\CashFundMovementPlan;
use App\Modules\Payments\CashClose\Services\CashFundMovementState;
use App\Modules\Payments\Refunds\Services\CashReservationState;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;

/** Source identity only. Caller cannot choose signed amount, recipient, site or event type. */
final class PostCashFundMovement
{
    public function __construct(private CashLocks $locks, private Access $access, private CashFundMovementState $state,
        private CashReservationState $reservations, private CashFundMovementPlan $plans, private Clock $clock) {}

    public function post(User $actor, string $id): CashEvent
    {
        $this->locks->transaction();
        $identity = CashFundMovement::query()->whereKey($id)->firstOrFail();
        $this->locks->site($identity->site_id);
        $source = CashFundMovement::query()->whereKey($id)->lockForUpdate()->firstOrFail();
        $shift = $this->locks->shift($source->site_id, $source->shift_id);
        $cash = $this->locks->session($shift, $source->cash_session_id);
        $this->access->authorize($actor, 'cash.remit', $source->site_id);
        Guard::check($actor->id === $source->recipient_id, 'CASH_MOVEMENT_RECIPIENT_MISMATCH');
        $claim = RequestResult::query()->whereKey($source->finalize_request_result_id)->lockForUpdate()->firstOrFail();
        $context = new CommandContext($actor->id, CashFundMovementResult::CONFIRM, $claim->request_key, $source->site_id);
        $before = $this->state->beforePosting($id, $context);
        $reservations = $this->reservations->beforePostingMovement($id, $context);
        $input = ConfirmCashFundMovementData::from($source->finalization_manifest['normalized_payload']);
        $plan = $this->plans->confirm($reservations, $before->body['movement'], $input);
        Guard::check(Guard::same($plan, $source->finalization_manifest['plan']) && $cash->posted_balance === $plan['cash_balance_before']
            && $cash->version === $plan['cash_version_before'] && $cash->last_sequence === $plan['cash_sequence_before'], 'CASH_MOVEMENT_CASH_CHANGED');
        $event = CashEvent::query()->create(['cash_session_id' => $cash->id, 'site_id' => $source->site_id,
            'shift_id' => $source->shift_id, 'business_period_id' => $source->business_period_id, 'sequence' => $plan['cash_sequence_after'],
            'event_type' => 'MID_SHIFT_REMITTANCE', 'source_type' => 'CASH_FUND_MOVEMENT', 'source_id' => $source->id,
            'cash_fund_movement_id' => $source->id, 'signed_amount' => $plan['cash_delta'], 'actor_id' => $actor->id,
            'event_at' => $source->confirmed_at, 'posted_at' => $this->clock->now()]);
        $cash->fill(['posted_balance' => $plan['cash_balance_after'], 'version' => $plan['cash_version_after'],
            'last_sequence' => $plan['cash_sequence_after']])->save();

        return $event;
    }
}
