<?php

declare(strict_types=1);

namespace App\Modules\Cash\Actions;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Cash\Sources\CashSourceRegistry;
use App\Modules\Identity\Access;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Sources\RefundPayoutSourceProof;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use Illuminate\Support\Facades\DB;

/** Parent owns locks/backlinks and obligation projection; this helper posts exactly one proven cash leg. */
final class PostRefundPayout
{
    public function __construct(private PaymentRuntime $runtime, private Access $access, private RefundPayoutSourceProof $proof, private Clock $clock,
        private CashSourceRegistry $registry) {}

    public function post(User $actor, string $payoutId): CashEvent
    {
        $this->runtime->assertFull();
        Guard::check(DB::transactionLevel() > 0, 'REFUND_POSTING_CONTEXT');
        $source = $this->registry->refundPayout($payoutId, true);
        $this->runtime->active($source->site_id);
        $this->access->authorize($actor, 'payments.view', $source->site_id);
        $this->access->authorize($actor, 'refund.pay', $source->site_id);
        $shift = Shift::query()->whereKey($source->shift_id)->lockForUpdate()->firstOrFail();
        $cash = CashSession::query()->whereKey($source->cash_session_id)->lockForUpdate()->firstOrFail();
        Guard::check($actor->id === $source->cashier_id && $shift->status === 'OPEN' && $shift->operating_mode === 'STOCK_AND_CASH'
            && $shift->site_id === $source->site_id && $shift->business_period_id === $source->business_period_id
            && $cash->site_id === $source->site_id && $cash->shift_id === $shift->id && $cash->business_period_id === $shift->business_period_id
            && $cash->state === 'OPEN', 'REFUND_POSTING_SCOPE');
        $request = RequestResult::query()->whereKey($source->request_result_id)->lockForUpdate()->firstOrFail();
        $context = new CommandContext($actor->id, RefundCommandResult::POST, $request->request_key, $source->site_id);
        $leg = $this->proof->postingCash($payoutId, $context, DB::connection()->getName());
        Guard::check($cash->posted_balance === $leg['cash_balance_before'] && $cash->version === $leg['cash_version_before']
            && $cash->last_sequence === $leg['cash_sequence_before'], 'REFUND_CASH_CHANGED');
        $event = CashEvent::query()->create(['cash_session_id' => $cash->id, 'site_id' => $source->site_id,
            'shift_id' => $source->shift_id, 'business_period_id' => $source->business_period_id, 'sequence' => $leg['cash_sequence_after'],
            'event_type' => 'REFUND_PAYOUT', 'signed_amount' => $leg['cash_signed_amount'], 'source_type' => 'REFUND_PAYOUT', 'source_id' => $source->id,
            'refund_payout_id' => $source->id, 'actor_id' => $actor->id, 'event_at' => $source->paid_at, 'posted_at' => $this->clock->now()]);
        $cash->fill(['posted_balance' => $leg['cash_balance_after'], 'version' => $leg['cash_version_after'], 'last_sequence' => $leg['cash_sequence_after']])->save();

        return $event;
    }
}
