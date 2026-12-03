<?php

declare(strict_types=1);

namespace Tests\Concurrency\Payments\CashClose;

use App\Models\AuditLog;
use App\Models\CashEvent;
use App\Models\CashFundMovement;
use App\Models\CashHandoverLine;
use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\Permission;
use App\Models\RefundObligation;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovementConfirmation;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\Refunds\Actions\PreviewRefundPayoutIntent;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Payments\CashClose\CashMovementCommandTestCase;
use Tests\Support\CashOpeningCommand;

final class MovementConcurrencyTest extends CashMovementCommandTestCase
{
    public static function orders(): iterable
    {
        yield 'remittance first' => [true];
        yield 'competitor first' => [false];
    }

    public function test_two_pending_remittances_cannot_reserve_the_same_cash(): void
    {
        $this->prepareCorrectionReceipt();
        $recipient = $this->movementActor();
        $input = $this->movementInput($recipient, '200000');
        $preview = app(PreviewCashFundMovement::class)->handle($this->actor, $input);
        $input['preview_token'] = $preview['preview_token'];
        $race = $this->race('movement_cap', $this->spec('MOVEMENT_CREATE', 'movement-cap-a', $input),
            $this->spec('MOVEMENT_CREATE', 'movement-cap-b', $input));
        $this->assertSame('PENDING_CONFIRMATION', $race['a']['result']['status']);
        $this->assertSame('CASH_OUTGOING_INSUFFICIENT', $race['b']['error_code']);
        $this->assertSame(1, CashFundMovement::query()->count());
        $this->assertSame('300000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertCommand('movement-cap-a', true);
        $this->assertCommand('movement-cap-b', false);
        $this->assertRace($race);
    }

    public function test_actual_site_fk_lock_upgrade_deadlock_retries_the_whole_movement_without_double_reservation(): void
    {
        $this->prepareCorrectionReceipt();
        $input = $this->movementInput($this->movementActor(), '80000');
        $input['preview_token'] = app(PreviewCashFundMovement::class)->handle($this->actor, $input)['preview_token'];
        $race = $this->race('upgrade_retry', $this->spec('MOVEMENT_CREATE', 'movement-retry-a', $input),
            $this->spec('MOVEMENT_CREATE', 'movement-retry-b', $input));
        $outcomes = array_values($race);
        $successes = array_values(array_filter($outcomes, fn (array $outcome): bool => isset($outcome['result'])));
        $failures = array_values(array_filter($outcomes, fn (array $outcome): bool => isset($outcome['error_code'])));
        $this->assertCount(1, $successes);
        $this->assertCount(1, $failures);
        $this->assertSame('CASH_MOVEMENT_PREVIEW_STALE', $failures[0]['error_code']);
        $this->assertContains(1213, array_column([...$race['a']['mysql_failures'], ...$race['b']['mysql_failures']], 'errno'));
        $this->assertGreaterThanOrEqual(3, $race['a']['claim_attempts'] + $race['b']['claim_attempts']);
        $this->assertSame(1, CashFundMovement::query()->count());
        $this->assertSame('80000', CashFundMovement::query()->sole()->amount);
        $this->assertSame('300000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame(1, RequestResult::query()->whereIn('request_key', ['movement-retry-a', 'movement-retry-b'])->count());
        $this->assertRace($race, observedWait: false);
    }

    #[DataProvider('orders')]
    public function test_refund_and_remittance_compete_for_one_verified_union(bool $movementFirst): void
    {
        $receipt = $this->prepareCorrectionReceipt('1000000', '300000', '0');
        $this->approveCorrection($this->createCorrection($this->correctionCustomerInput($receipt)));
        $obligation = RefundObligation::query()->sole();
        $recipient = $this->movementActor();
        $movement = $this->movementInput($recipient, '200000');
        $movement['preview_token'] = app(PreviewCashFundMovement::class)->handle($this->actor, $movement)['preview_token'];
        $refund = $this->payoutIntentInput($obligation, '200000');
        $refund['preview_token'] = app(PreviewRefundPayoutIntent::class)->handle($this->actor, $refund)['preview_token'];
        $race = $this->race('outgoing_union',
            $this->spec($movementFirst ? 'MOVEMENT_CREATE' : 'CREATE', 'union-a', $movementFirst ? $movement : $refund),
            $this->spec($movementFirst ? 'CREATE' : 'MOVEMENT_CREATE', 'union-b', $movementFirst ? $refund : $movement));
        $this->assertSame('PENDING_CONFIRMATION', $race['a']['result']['status']);
        $this->assertSame($movementFirst ? 'REFUND_PREVIEW_STALE' : 'CASH_OUTGOING_INSUFFICIENT', $race['b']['error_code']);
        $this->assertSame($movementFirst ? 1 : 0, CashFundMovement::query()->count());
        $this->assertSame($movementFirst ? '0' : '200000', $obligation->fresh()->reserved_amount);
        $this->assertSame('300000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertCommand('union-a', true);
        $this->assertCommand('union-b', false);
        $this->assertRace($race);
    }

    #[DataProvider('orders')]
    public function test_receiver_actual_and_verified_cancel_have_one_terminal_outcome(bool $confirmFirst): void
    {
        $this->prepareCorrectionReceipt();
        $recipient = $this->movementActor();
        $movement = $this->createMovement($recipient);
        $confirm = $this->movementConfirmation($movement, '60000', true);
        $confirm['preview_token'] = app(PreviewCashFundMovementConfirmation::class)->handle($recipient, $confirm)['preview_token'];
        $cancel = ['schema' => 1, 'movement_id' => $movement->id, 'expected_version' => 1, 'confirmed_not_delivered' => true,
            'reason' => 'Người giao đã xác minh tiền vẫn chưa được giao.'];
        $race = $this->race('movement_terminal',
            $this->spec($confirmFirst ? 'MOVEMENT_CONFIRM' : 'MOVEMENT_CANCEL', 'movement-terminal-a', $confirmFirst ? $confirm : $cancel, $confirmFirst ? $recipient : $this->actor),
            $this->spec($confirmFirst ? 'MOVEMENT_CANCEL' : 'MOVEMENT_CONFIRM', 'movement-terminal-b', $confirmFirst ? $cancel : $confirm, $confirmFirst ? $this->actor : $recipient));
        $this->assertSame($confirmFirst ? 'POSTED' : 'CANCELLED', $race['a']['result']['status']);
        $this->assertSame('CASH_MOVEMENT_CHANGED', $race['b']['error_code']);
        $this->assertSame($confirmFirst ? '240000' : '300000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame($confirmFirst ? 1 : 0, CashEvent::query()->where('event_type', 'MID_SHIFT_REMITTANCE')->count());
        $this->assertCommand('movement-terminal-a', true);
        $this->assertCommand('movement-terminal-b', false);
        $this->assertRace($race);
    }

    public function test_duplicate_same_key_receiver_confirmation_replays_one_actual_cash_event(): void
    {
        $this->prepareCorrectionReceipt();
        $recipient = $this->movementActor();
        $movement = $this->createMovement($recipient);
        $input = $this->movementConfirmation($movement);
        $input['preview_token'] = app(PreviewCashFundMovementConfirmation::class)->handle($recipient, $input)['preview_token'];
        $race = $this->race('movement_same_key', $this->spec('MOVEMENT_CONFIRM', 'movement-same-key', $input, $recipient),
            $this->spec('MOVEMENT_CONFIRM', 'movement-same-key', $input, $recipient));
        $this->assertRefundResult($race['a']['result'], $race['b']['result']);
        $this->assertSame('200000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame(1, CashEvent::query()->where('event_type', 'MID_SHIFT_REMITTANCE')->count());
        $this->assertCommand('movement-same-key', true);
        $this->assertRace($race);
    }

    #[DataProvider('orders')]
    public function test_count_begin_and_remittance_confirmation_keep_uncertain_money_outside_counting(bool $confirmFirst): void
    {
        $this->prepareCorrectionReceipt();
        $recipient = $this->movementActor();
        $movement = $this->createMovement($recipient);
        $input = $this->movementConfirmation($movement);
        $input['preview_token'] = app(PreviewCashFundMovementConfirmation::class)->handle($recipient, $input)['preview_token'];
        $count = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'version' => Shift::query()->whereKey($this->shift)->firstOrFail()->version];
        $race = $this->race('movement_count',
            $this->spec($confirmFirst ? 'MOVEMENT_CONFIRM' : 'BEGIN_COUNT', 'movement-count-a', $confirmFirst ? $input : $count, $confirmFirst ? $recipient : $this->actor),
            $this->spec($confirmFirst ? 'BEGIN_COUNT' : 'MOVEMENT_CONFIRM', 'movement-count-b', $confirmFirst ? $count : $input, $confirmFirst ? $this->actor : $recipient));
        $money = $confirmFirst ? 'a' : 'b';
        $countRole = $confirmFirst ? 'b' : 'a';
        $this->assertSame('POSTED', $race[$money]['result']['status']);
        if ($confirmFirst) {
            $this->assertArrayHasKey('cash_count_id', $race[$countRole]['result']);
        } else {
            $this->assertSame('CASH_COUNT_PENDING_OUTGOING', $race[$countRole]['error_code']);
        }
        $this->assertSame('200000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame($confirmFirst ? 'COUNTING' : 'OPEN', $this->checkoutSession->fresh()->state);
        $this->assertCommand('movement-count-'.$money, true);
        $this->assertCommand('movement-count-'.$countRole, $confirmFirst);
        $this->assertRace($race);
    }

    public function test_recipient_permission_revocation_after_observed_site_wait_rolls_back_the_claim_and_money(): void
    {
        $this->prepareCorrectionReceipt();
        $recipient = $this->movementActor();
        $movement = $this->createMovement($recipient);
        $input = $this->movementConfirmation($movement);
        $input['preview_token'] = app(PreviewCashFundMovementConfirmation::class)->handle($recipient, $input)['preview_token'];
        $before = $this->rowDigests(['cash_sessions', 'cash_events', 'cash_fund_movements', 'request_results', 'audit_logs']);
        $race = $this->race('movement_acl_wait', $this->spec('REVOKE_CASH_REMIT', 'control', []),
            $this->spec('MOVEMENT_CONFIRM', 'movement-revoked', $input, $recipient), ['competitor_role_id' => $recipient->roles()->sole()->id]);
        $this->assertSame('FORBIDDEN', $race['b']['error_code']);
        $this->assertSame($before, $this->rowDigests(array_keys($before)));
        $this->assertCommand('movement-revoked', false);
        $this->assertRace($race);
    }

    #[DataProvider('orders')]
    public function test_collection_and_begin_count_capture_one_serial_cutoff_without_late_cash(bool $collectFirst): void
    {
        $this->prepareCorrectionReceipt();
        $input = $this->confirmCollection($this->collectionInput('100000'));
        $count = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'version' => Shift::query()->whereKey($this->shift)->firstOrFail()->version];
        $race = $this->race('collection_count',
            $this->spec($collectFirst ? 'COLLECT' : 'BEGIN_COUNT', 'cutoff-a', $collectFirst ? $input : $count),
            $this->spec($collectFirst ? 'BEGIN_COUNT' : 'COLLECT', 'cutoff-b', $collectFirst ? $count : $input));
        $countRole = $collectFirst ? 'b' : 'a';
        $this->assertArrayHasKey('cash_count_id', $race[$countRole]['result']);
        $this->assertSame('COUNTING', $this->checkoutSession->fresh()->state);
        $this->assertSame($collectFirst ? '400000' : '300000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame($collectFirst ? 2 : 1, CashEvent::query()->where('event_type', 'CUSTOMER_RECEIPT')->count());
        if (! $collectFirst) {
            $this->assertSame('SHIFT_COUNTING', $race['b']['error_code']);
        }
        $this->assertCommand('cutoff-a', true);
        $this->assertCommand('cutoff-b', $collectFirst);
        $this->assertRace($race);
    }

    public static function reservationOrders(): iterable
    {
        foreach (['MOVEMENT_CREATE', 'CREATE'] as $kind) {
            yield $kind.' first' => [$kind, true];
            yield 'count first '.$kind => [$kind, false];
        }
    }

    #[DataProvider('reservationOrders')]
    public function test_pending_outgoing_and_count_begin_cannot_cross_the_same_cutoff(string $kind, bool $reserveFirst): void
    {
        $receipt = $this->prepareCorrectionReceipt('1000000', '300000', '0');
        $this->approveCorrection($this->createCorrection($this->correctionCustomerInput($receipt)));
        if ($kind === 'MOVEMENT_CREATE') {
            $recipient = $this->movementActor();
            $input = $this->movementInput($recipient);
            $input['preview_token'] = app(PreviewCashFundMovement::class)->handle($this->actor, $input)['preview_token'];
        } else {
            $input = $this->payoutIntentInput(RefundObligation::query()->sole());
            $input['preview_token'] = app(PreviewRefundPayoutIntent::class)->handle($this->actor, $input)['preview_token'];
        }
        $count = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'version' => Shift::query()->whereKey($this->shift)->firstOrFail()->version];
        $race = $this->race('reservation_count',
            $this->spec($reserveFirst ? $kind : 'BEGIN_COUNT', 'pending-cutoff-a', $reserveFirst ? $input : $count),
            $this->spec($reserveFirst ? 'BEGIN_COUNT' : $kind, 'pending-cutoff-b', $reserveFirst ? $count : $input));
        if ($reserveFirst) {
            $this->assertSame('PENDING_CONFIRMATION', $race['a']['result']['status']);
        } else {
            $this->assertArrayHasKey('cash_count_id', $race['a']['result']);
        }
        $this->assertSame($reserveFirst ? 'CASH_COUNT_PENDING_OUTGOING' : ($kind === 'MOVEMENT_CREATE' ? 'CASH_SESSION_NOT_OPEN' : 'SHIFT_COUNTING'),
            $race['b']['error_code']);
        $this->assertSame($reserveFirst ? 'OPEN' : 'COUNTING', $this->checkoutSession->fresh()->state);
        $this->assertSame('300000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertCommand('pending-cutoff-a', true);
        $this->assertCommand('pending-cutoff-b', false);
        $this->assertRace($race);
    }

    public function test_two_actual_handover_receipts_cannot_overaccept_the_same_sent_money(): void
    {
        [$line, $recipient] = $this->sentHandover('NEXT_SHIFT');
        $input = ['handover_line_id' => $line->id, 'expected_version' => 1, 'actual_amount' => '400000',
            'evidence_note' => 'Người nhận đã kiểm đếm và thực nhận số tiền này.'];
        $race = $this->race('handover_receipt_cap', $this->spec('HANDOVER_RECEIVE', 'receive-cap-a', $input, $recipient),
            $this->spec('HANDOVER_RECEIVE', 'receive-cap-b', $input, $recipient));
        $this->assertSame('400000', $race['a']['result']['accepted_amount']);
        $this->assertSame('CASH_HANDOVER_VERSION_CONFLICT', $race['b']['error_code']);
        $this->assertSame(['400000', '100000', 2], [$line->fresh()->accepted_amount, $line->fresh()->outstanding_amount, $line->fresh()->version]);
        $this->assertSame(1, CashSource::query()->where('source_kind', 'HANDOVER_RECEIPT')->count());
        $this->assertSame('400000', CashSource::query()->where('source_kind', 'HANDOVER_RECEIPT')->sole()->confirmed_amount);
        $this->assertCommand('receive-cap-a', true);
        $this->assertCommand('receive-cap-b', false);
        $this->assertRace($race);
    }

    public function test_two_retained_releases_cannot_delegate_the_same_custody_twice(): void
    {
        [$line, $recipient] = $this->sentHandover('RETAINED');
        $input = ['handover_line_id' => $line->id, 'expected_version' => 1, 'destination_type' => 'NEXT_SHIFT',
            'recipient_id' => $recipient->id, 'amount' => '400000'];
        $race = $this->race('retained_release_cap', $this->spec('RETAINED_RELEASE', 'release-cap-a', $input),
            $this->spec('RETAINED_RELEASE', 'release-cap-b', $input));
        $this->assertSame('SENT', $race['a']['result']['status']);
        $this->assertSame('CASH_HANDOVER_VERSION_CONFLICT', $race['b']['error_code']);
        $this->assertSame(['0', '500000', 2], [$line->fresh()->accepted_amount, $line->fresh()->outstanding_amount, $line->fresh()->version]);
        $this->assertSame(1, CashHandoverLine::query()->where('parent_line_id', $line->id)->count());
        $this->assertSame('400000', CashHandoverLine::query()->where('parent_line_id', $line->id)->sole()->amount_sent);
        $this->assertSame(0, CashSource::query()->where('source_kind', 'HANDOVER_RECEIPT')->count());
        $this->assertCommand('release-cap-a', true);
        $this->assertCommand('release-cap-b', false);
        $this->assertRace($race);
    }

    public function test_same_actual_handover_source_funds_one_target_once_across_two_request_keys(): void
    {
        [$line, $recipient] = $this->sentHandover('NEXT_SHIFT');
        $received = app(ReceiveCashHandover::class)->handle($recipient, 'funding-actual-receipt', ['handover_line_id' => $line->id,
            'expected_version' => 1, 'actual_amount' => '500000', 'evidence_note' => 'Đã kiểm đếm và nhận đủ tiền bàn giao.']);
        $this->actor = $recipient;
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'race-next-period', ['start_date' => '2026-12-05', 'end_date' => '2026-12-06']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'race-next-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $opened = app(CashOpeningCommand::class)->handle($this->actor, 'race-next-open', $this->site->id, $period['document_id'], ['opening_amount' => '0', 'cash_source_ids' => []]);
        $this->checkoutSession = CashSession::query()->whereKey($opened['cash_session_id'])->firstOrFail();
        $this->shift = $this->checkoutSession->shift_id;
        $source = CashSource::query()->whereKey($received['cash_source_id'])->firstOrFail();
        $input = $this->fundInput($this->checkoutSession, $source);
        $race = $this->race('handover_funding_once', $this->spec('FUNDING', 'handover-fund-a', $input), $this->spec('FUNDING', 'handover-fund-b', $input));
        $this->assertSame('500000', $race['a']['result']['funding_amount']);
        $this->assertSame('CASH_SESSION_VERSION_CONFLICT', $race['b']['error_code']);
        $this->assertSame(1, DB::table('cash_source_uses')->where('cash_source_id', $source->id)->count());
        $this->assertSame('500000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame(1, CashEvent::query()->where('cash_session_id', $this->checkoutSession->id)->where('event_type', 'FUNDING')->count());
        $this->assertCommand('handover-fund-a', true);
        $this->assertCommand('handover-fund-b', false);
        $this->assertRace($race);
    }

    /** @return array{CashHandoverLine,User} */
    private function sentHandover(string $destination): array
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->closeCashCount($this->beginCashCount());
        $recipient = $this->movementActor(Permission::query()->pluck('code')->all());
        $created = app(CreateCashHandover::class)->handle($this->actor, 'race-handover-create', ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'race-handover-send', ['handover_id' => $created['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => $destination, 'recipient_id' => $destination === 'RETAINED' ? $this->actor->id : $recipient->id, 'amount' => '500000']]]);

        return [CashHandoverLine::query()->where('handover_id', $created['document_id'])->sole(), $recipient];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function spec(string $action, string $key, array $input, ?User $actor = null): array
    {
        return ['action' => $action, 'key' => $key, 'input' => $input, 'actor_id' => ($actor ?? $this->actor)->id];
    }

    /** @param array<string,mixed> $a @param array<string,mixed> $b @param array<string,mixed> $extra @return array<string,mixed> */
    private function race(string $scenario, array $a, array $b, array $extra = []): array
    {
        return (new CashMovementProcessHarness)->run($scenario, ['site_id' => $this->site->id, 'shift_id' => $this->shift,
            'account_id' => $this->account()->id, 'cash_session_id' => $this->checkoutSession->id, 'obligation_id' => null,
            'a' => $a, 'b' => $b, ...$extra]);
    }

    private function assertCommand(string $key, bool $committed): void
    {
        $this->assertSame($committed ? 1 : 0, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame($committed ? 2 : 0, AuditLog::query()->where('request_key', $key)->count());
    }

    /** @param array<string,mixed> $race */
    private function assertRace(array $race, bool $observedWait = true): void
    {
        if ($observedWait) {
            $this->assertNotNull($race['a']['contention']);
            $this->assertSame($race['b']['connection_id'], $race['a']['contention']['connection_id']);
            $this->assertContains($race['a']['contention']['kind'], ['REQUEST_CLAIM_WAIT', 'SITE_FOR_UPDATE_WAIT']);
        }
        $this->assertNotSame($race['a']['pid'], $race['b']['pid']);
        $this->assertNotSame($race['a']['connection_id'], $race['b']['connection_id']);
        foreach ($race as $outcome) {
            $this->assertSame('full', $outcome['schema_profile']);
            $this->assertSame('READ-COMMITTED', $outcome['isolation']);
            $this->assertSame(1, $outcome['foreign_key_checks']);
            $this->assertSame(0, $outcome['transaction_level']);
            $this->assertSame(0, $outcome['report_transaction_level']);
            $this->assertSame($this->site->id, $outcome['site_id']);
            $this->assertSame(hash_file('sha256', __DIR__.'/worker.php'), $outcome['worker_sha256']);
        }
        $this->assertLedgersReconcile();
    }
}
