<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\CashCount;
use App\Models\CashEvent;
use App\Models\RefundObligation;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Modules\Cash\Queries\CashReconciliation;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Actions\CancelCashFundMovement;
use App\Modules\Payments\CashClose\Actions\ConfirmCashFundMovement;
use App\Modules\Payments\CashClose\Actions\CreateCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovementConfirmation;
use App\Modules\Payments\CashClose\Data\CashFundMovementResult;
use App\Modules\Payments\CashClose\Services\CashFundMovementState;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Actions\PreviewRefundPayoutIntent;
use App\Modules\Payments\Refunds\Services\CashReservationState;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;

final class MovementWorkflowTest extends CashMovementCommandTestCase
{
    public function test_partial_receiver_confirmation_preserves_cash_until_actual_and_blocks_counting_while_uncertain(): void
    {
        $this->prepareCorrectionReceipt();
        $recipient = $this->movementActor();
        $baseline = $this->checkoutSession->fresh();
        $movement = $this->createMovement($recipient);
        $this->assertSame([$baseline->posted_balance, $baseline->version, $baseline->last_sequence],
            [$baseline->fresh()->posted_balance, $baseline->fresh()->version, $baseline->fresh()->last_sequence]);
        $this->assertSame('PENDING_CONFIRMATION', $movement->status);
        $beforeBlocked = $this->rowDigests();
        $this->domain('CASH_COUNT_PENDING_OUTGOING', fn () => $this->beginCashCount());
        $this->assertSame($beforeBlocked, $this->rowDigests());
        $this->assertSame(0, CashCount::query()->count());
        $this->assertSame('OPEN', Shift::query()->whereKey($this->shift)->firstOrFail()->status);
        $input = $this->movementConfirmation($movement, '60000', true);
        $preview = app(PreviewCashFundMovementConfirmation::class)->handle($recipient, $input);
        $this->assertNoCashAggregate($preview);
        $payload = [...$input, 'preview_token' => $preview['preview_token']];
        $result = app(ConfirmCashFundMovement::class)->handle($recipient, 'movement-partial', $payload);
        $this->assertSame('60000', $result['actual_amount']);
        $this->assertNoCashAggregate($result);
        $this->assertSame(['240000', $baseline->version + 1, (string) ((int) $baseline->last_sequence + 1)],
            [$baseline->fresh()->posted_balance, $baseline->fresh()->version, $baseline->fresh()->last_sequence]);
        $event = CashEvent::query()->where('event_type', 'MID_SHIFT_REMITTANCE')->sole();
        $this->assertSame(['-60000', $recipient->id, $movement->id], [$event->signed_amount, $event->actor_id, $event->cash_fund_movement_id]);
        $state = app(ReadSnapshot::class)->run(fn () => app(CashReservationState::class)->read($baseline->id));
        $this->assertSame(['0', '240000', 0], [$state->body['reserved_amount'], $state->body['available_amount'], $state->body['pending_count']]);
        $beforeReplay = $this->rowDigests();
        $this->assertRefundResult($result, app(ConfirmCashFundMovement::class)->handle($recipient, 'movement-partial', $payload));
        $this->assertSame($beforeReplay, $this->rowDigests());
        $this->assertLedgersReconcile();
        $count = $this->beginCashCount();
        $this->assertSame('240000', $count->expected_amount);
        $this->assertSame('COUNTING', $baseline->fresh()->state);
    }

    public function test_verified_cancellation_by_giver_releases_without_cash_event_and_creator_result_remains_historical(): void
    {
        $this->prepareCorrectionReceipt();
        $recipient = $this->movementActor();
        $movement = $this->createMovement($recipient);
        $cash = $this->checkoutSession->fresh();
        $before = $this->rowDigests(['cash_events', 'cash_sessions', 'receivable_entries', 'customer_site_accounts']);
        $input = ['schema' => 1, 'movement_id' => $movement->id, 'expected_version' => 1,
            'confirmed_not_delivered' => true, 'reason' => 'Người giao và người nhận đã xác minh chưa giao bất kỳ tiền nào.'];
        $result = app(CancelCashFundMovement::class)->handle($this->actor, 'movement-cancel', $input);
        $this->assertSame(['CANCELLED', 2, null, null], [$result['status'], $result['version'], $result['actual_amount'], $result['cash_event_id']]);
        $this->assertSame($before, $this->rowDigests(array_keys($before)));
        $this->assertSame(0, CashEvent::query()->where('event_type', 'MID_SHIFT_REMITTANCE')->count());
        $claim = RequestResult::query()->whereKey($movement->create_request_result_id)->firstOrFail();
        $this->assertSame(['PENDING_CONFIRMATION', 1, null], [$claim->result_payload['status'], $claim->result_payload['version'], $claim->result_payload['actual_amount']]);
        $beforeReplay = $this->rowDigests();
        $replay = app(CreateCashFundMovement::class)->handle($this->actor, 'movement-create',
            [...$movement->create_manifest['normalized_payload'], 'preview_token' => 'The expired preview does not authorize a new command.']);
        $this->assertRefundResult($claim->result_payload, $replay);
        $this->assertSame($beforeReplay, $this->rowDigests());
        $this->assertSame('300000', $cash->fresh()->posted_balance);
        $this->assertLedgersReconcile();
    }

    public function test_refund_reservation_prevents_new_remittance_from_spending_the_same_money(): void
    {
        $receipt = $this->prepareCorrectionReceipt('1000000', '300000', '0');
        $this->approveCorrection($this->createCorrection($this->correctionCustomerInput($receipt)));
        $obligation = RefundObligation::query()->sole();
        $this->createIntent($obligation, '200000');
        $recipient = $this->movementActor();
        $before = $this->rowDigests();
        $this->domain('CASH_OUTGOING_INSUFFICIENT', fn () => app(PreviewCashFundMovement::class)->handle($this->actor, $this->movementInput($recipient, '100001')));
        $this->assertSame($before, $this->rowDigests());
        $movement = $this->createMovement($recipient, '100000');
        $state = app(ReadSnapshot::class)->run(fn () => app(CashReservationState::class)->read($this->checkoutSession->id));
        $this->assertSame(['300000', '0', 2], [$state->body['reserved_amount'], $state->body['available_amount'], $state->body['pending_count']]);
        $this->assertSame('PENDING_CONFIRMATION', $movement->status);
        $this->assertLedgersReconcile();
    }

    public function test_remittance_reservation_prevents_refund_from_spending_the_same_money(): void
    {
        $receipt = $this->prepareCorrectionReceipt('1000000', '300000', '0');
        $this->approveCorrection($this->createCorrection($this->correctionCustomerInput($receipt)));
        $obligation = RefundObligation::query()->sole();
        $recipient = $this->movementActor();
        $movement = $this->createMovement($recipient, '200000');
        $before = $this->rowDigests();
        $this->domain('REFUND_CASH_INSUFFICIENT', fn () => app(PreviewRefundPayoutIntent::class)->handle($this->actor, $this->payoutIntentInput($obligation, '100001')));
        $this->assertSame($before, $this->rowDigests());
        $intent = $this->createIntent($obligation, '100000');
        $state = app(ReadSnapshot::class)->run(fn () => app(CashReservationState::class)->read($this->checkoutSession->id));
        $this->assertSame(['100000', '200000', '300000', 2], [$state->body['refund_reserved_amount'], $state->body['movement_reserved_amount'],
            $state->body['reserved_amount'], $state->body['pending_count']]);
        $this->assertLedgersReconcile();
        $this->confirmMovement($recipient, $this->movementConfirmation($movement, '150000', true));
        $this->assertSame('150000', $this->checkoutSession->fresh()->posted_balance);
        app(PostRefundPayout::class)->handle($this->actor, 'movement-union-refund-post', $this->confirmationInput($intent));
        $this->assertSame('50000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame(['-150000', '-100000'], CashEvent::query()->whereIn('event_type', ['MID_SHIFT_REMITTANCE', 'REFUND_PAYOUT'])
            ->orderBy('sequence')->pluck('signed_amount')->all());
        $this->assertLedgersReconcile();
    }

    public function test_only_exact_current_receiver_can_confirm_and_delegated_cancellation_uses_capability(): void
    {
        $this->prepareCorrectionReceipt();
        $recipient = $this->movementActor();
        $unrelated = $this->movementActor();
        $movement = $this->createMovement($recipient);
        $input = $this->movementConfirmation($movement);
        $before = $this->rowDigests();
        $this->domain('CASH_MOVEMENT_RECIPIENT_MISMATCH', fn () => app(PreviewCashFundMovementConfirmation::class)->handle($unrelated, $input));
        $this->domain('CASH_MOVEMENT_RECIPIENT_MISMATCH', fn () => app(PreviewCashFundMovementConfirmation::class)->handle($this->actor, $input));
        $this->assertSame($before, $this->rowDigests());
        $delegate = $this->movementActor(['cash.view', 'cash.remit', 'cash.handover.resolve']);
        app(CancelCashFundMovement::class)->handle($delegate, 'movement-delegate-cancel', ['schema' => 1, 'movement_id' => $movement->id,
            'expected_version' => 1, 'confirmed_not_delivered' => true, 'reason' => 'Người được phân quyền đã xác minh khoản tiền hoàn toàn chưa giao.']);
        $this->assertSame($delegate->id, $movement->fresh()->cancelled_by);
        $this->assertLedgersReconcile();
    }

    public function test_committed_reader_does_not_accept_historical_claim_tampering_or_arbitrary_pending_exemption(): void
    {
        $this->prepareCorrectionReceipt();
        $recipient = $this->movementActor();
        $movement = $this->createMovement($recipient);
        $claim = RequestResult::query()->whereKey($movement->create_request_result_id)->firstOrFail();
        $payload = [...$claim->result_payload, 'cash_balance' => '300000'];
        DB::table('request_results')->where('id', $claim->id)->update(['result_payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);
        try {
            app(ReadSnapshot::class)->run(fn () => app(CashFundMovementState::class)->read($movement->id));
            $this->fail('Historical claim corruption must invalidate the source.');
        } catch (DomainError $error) {
            $this->assertSame('CASH_MOVEMENT_COMMAND_PROOF', $error->errorCode);
        }
        $this->assertFalse(app(CashReconciliation::class)->reconcile()['ok']);
        DB::table('request_results')->where('id', $claim->id)->update(['result_payload' => json_encode($claim->result_payload, JSON_THROW_ON_ERROR)]);
        $context = new CommandContext($this->actor->id, CashFundMovementResult::CREATE, $claim->request_key, $this->site->id);
        $this->domain('CASH_MOVEMENT_CURRENT_CLAIM', fn () => DB::transaction(fn () => app(CashFundMovementState::class)->assertPosting($movement->id, $context)));
        $this->assertLedgersReconcile();
    }
}
