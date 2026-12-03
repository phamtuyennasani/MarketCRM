<?php

declare(strict_types=1);

namespace Tests\Concurrency\Payments\Refunds;

use App\Models\AuditLog;
use App\Models\CashCount;
use App\Models\PaymentReceipt;
use App\Models\Permission;
use App\Models\ReceivableEntry;
use App\Models\RefundObligation;
use App\Models\RefundPayout;
use App\Models\RefundPayoutIntent;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Actions\PreviewRefundPayoutIntent;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Sales\Actions\PostSale;
use App\Support\Clock\Clock;
use App\Support\Commands\RequestResultLookup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Payments\Refunds\RefundsCommandTestCase;

final class RefundConcurrencyTest extends RefundsCommandTestCase
{
    public function test_cn44_two_actual_payouts_compete_for_final_150000_and_lost_post_response_looks_up_one_immutable_result(): void
    {
        $this->prepareCheckout();
        $resolution = $this->receiveReturn(Sale::query()->findOrFail($this->checkout()['document_id']), '*');
        $approved = $this->approveReturn($this->returnApprovalInput($resolution, '250000', '150000'));
        $obligation = RefundObligation::query()->findOrFail($approved['refund_obligation_id']);
        $first = $this->createIntent($obligation, '100000', 'cn44-first-intent');
        app(PostRefundPayout::class)->handle($this->actor, 'cn44-first-post', $this->confirmationInput($first, '100000'));
        $this->assertSame(['100000', '150000', '0', 3], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount,
            $obligation->fresh()->reserved_amount, $obligation->fresh()->version]);
        $this->assertSame('150000', $this->checkoutSession->fresh()->posted_balance);
        $other = $this->competitor();
        $race = $this->race('cn44_final_reservation', $obligation,
            $this->spec('CREATE', 'cn44-last-intent-a', $this->intentFor($obligation->fresh(), '150000')),
            $this->spec('CREATE', 'cn44-last-intent-b', $this->intentFor($obligation->fresh(), '150000', $other), $other));
        $this->assertSame('PENDING_CONFIRMATION', $race['a']['result']['status']);
        $this->assertSame('REFUND_PREVIEW_STALE', $race['b']['error_code']);
        $this->assertSame(['100000', '150000', '150000', 4], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount,
            $obligation->fresh()->reserved_amount, $obligation->fresh()->version]);
        $this->assertCommand('cn44-last-intent-a', true);
        $this->assertCommand('cn44-last-intent-b', false);
        $this->assertRace($race);

        $last = RefundPayoutIntent::query()->findOrFail($race['a']['result']['document_id']);
        $input = $this->confirmationInput($last, '150000');
        try {
            // Transport loses the response only after the real owning command committed.
            app(PostRefundPayout::class)->handle($this->actor, 'cn44-last-post', $input);
            throw new RuntimeException('CN44 response lost after committed actual cash delivery.');
        } catch (RuntimeException $error) {
            $this->assertSame('CN44 response lost after committed actual cash delivery.', $error->getMessage());
        }
        $payout = RefundPayout::query()->where('payout_intent_id', $last->id)->sole();
        $expected = RefundCommandResult::fromSourceFacts($payout->attributesToArray(), RefundCommandResult::POST);
        $beforeLookup = $this->rowDigests();
        $lookup = app(RequestResultLookup::class)->handle($this->actor, ['site_id' => $this->site->id,
            'operation' => RefundCommandResult::POST, 'request_key' => 'cn44-last-post']);
        $this->assertRefundResult([...$expected, 'request_key' => 'cn44-last-post'], $lookup);
        $this->assertRefundResult($expected, app(PostRefundPayout::class)->handle($this->actor, 'cn44-last-post', $input));
        $this->assertSame($beforeLookup, $this->rowDigests());
        $this->assertSame(['250000', '0', '0', 'SETTLED', 5], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount,
            $obligation->fresh()->reserved_amount, $obligation->fresh()->status, $obligation->fresh()->version]);
        $this->assertSame(['100000', '150000'], RefundPayout::query()->orderBy('amount')->pluck('amount')->all());
        $this->assertSame(2, DB::table('cash_events')->where('event_type', 'REFUND_PAYOUT')->count());
        $this->assertSame('-250000', (string) DB::table('cash_events')->where('event_type', 'REFUND_PAYOUT')->sum('signed_amount'));
        $this->assertSame('0', $this->checkoutSession->fresh()->posted_balance);
        $this->assertLedgersReconcile();
    }

    public function test_cn41_two_distinct_keys_approve_one_return_once_without_duplicate_debt_obligation_or_outbox(): void
    {
        $this->prepareCheckout();
        $resolution = $this->receiveReturn(Sale::query()->findOrFail($this->checkout()['document_id']));
        $other = $this->competitor();
        $input = $this->returnApprovalInput($resolution);
        $a = [...$input, 'preview_token' => app(PreviewReturnResolution::class)->handle($this->actor, $input)['preview_token']];
        $b = [...$input, 'preview_token' => app(PreviewReturnResolution::class)->handle($other, $input)['preview_token']];
        $before = $this->rowDigests(['sales', 'sale_items', 'sale_returns', 'sale_return_lines', 'stock_events', 'stock_movements',
            'stock_balances', 'cash_sessions', 'cash_events']);
        $accountVersion = $this->account()->version;
        $race = $this->race('same_return_approval', null, $this->spec('APPROVE', 'cn41-approve-a', $a),
            $this->spec('APPROVE', 'cn41-approve-b', $b, $other));

        $this->assertSame([$this->actor->id, $other->id], [$race['a']['actor_id'], $race['b']['actor_id']]);
        $this->assertSame('APPROVED_PENDING_PAYOUT', $race['a']['result']['status']);
        $this->assertSame('RETURN_RESOLUTION_CHANGED', $race['b']['error_code']);
        $this->assertSame(409, $race['b']['status']);
        $this->assertSame(['APPROVED_PENDING_PAYOUT', 2, $this->actor->id],
            [$resolution->fresh()->status, $resolution->fresh()->version, $resolution->fresh()->approved_by]);
        $this->assertSame(['1075000', $accountVersion + 1], [$this->account()->balance, $this->account()->version]);
        $this->assertSame(1, ReceivableEntry::query()->where('entry_type', 'RETURN_DEBT_CANCEL')->count());
        $entry = ReceivableEntry::query()->where('entry_type', 'RETURN_DEBT_CANCEL')->sole();
        $this->assertSame(['-75000', $race['a']['result']['debt_entry_id']], [$entry->signed_amount, $entry->id]);
        $this->assertSame(1, RefundObligation::query()->count());
        $obligation = RefundObligation::query()->sole();
        $this->assertSame(['125000', '0', '125000', '0', 1, $race['a']['result']['refund_obligation_id']],
            [$obligation->approved_amount, $obligation->paid_amount, $obligation->remaining_amount, $obligation->reserved_amount,
                $obligation->version, $obligation->id]);
        $this->assertSame(0, RefundPayout::query()->count());
        foreach (['return-financial-resolution.approved', 'refund-obligation.available'] as $type) {
            $this->assertSame(1, DB::table('notification_events')->where('type', $type)->count());
        }
        $this->assertSame($before, $this->rowDigests(array_keys($before)));
        $this->assertCommand('cn41-approve-a', true);
        $this->assertCommand('cn41-approve-b', false);
        $this->assertRace($race);
    }

    public function test_two_reservations_from_one_base_cannot_overbook_the_obligation(): void
    {
        $obligation = $this->correctionObligation();
        $other = $this->competitor();
        $race = $this->race('reservation_cap', $obligation, $this->spec('CREATE', 'cap-a', $this->intentFor($obligation, '80000')),
            $this->spec('CREATE', 'cap-b', $this->intentFor($obligation, '80000', $other), $other));
        $this->assertSame('PENDING_CONFIRMATION', $race['a']['result']['status']);
        $this->assertSame('REFUND_PREVIEW_STALE', $race['b']['error_code']);
        $this->assertSame(['80000', 2], [$obligation->fresh()->reserved_amount, $obligation->fresh()->version]);
        $this->assertCommand('cap-a', true);
        $this->assertCommand('cap-b', false);
        $this->assertRace($race);
    }

    public static function transportKeys(): iterable
    {
        yield 'same transport key' => [true];
        yield 'new transport key terminal alias' => [false];
    }

    #[DataProvider('transportKeys')]
    public function test_two_actual_posts_write_one_cash_event_and_return_one_immutable_result(bool $sameKey): void
    {
        $obligation = $this->correctionObligation();
        $intent = $this->createIntent($obligation);
        $input = $this->confirmationInput($intent);
        $race = $this->race('post_duplicate', $obligation, $this->spec('POST', 'post-a', $input), $this->spec('POST', $sameKey ? 'post-a' : 'post-b', $input));
        $this->assertRefundResult($race['a']['result'], $race['b']['result']);
        $this->assertSame(1, RefundPayout::query()->count());
        $this->assertSame(1, DB::table('cash_events')->where('event_type', 'REFUND_PAYOUT')->count());
        $this->assertSame(['100000', '0', '0', 3], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount,
            $obligation->fresh()->reserved_amount, $obligation->fresh()->version]);
        $this->assertSame('400000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertCommand('post-a', true);
        if (! $sameKey) {
            $this->assertCommand('post-b', true);
        }
        $this->assertRace($race);
    }

    public static function orders(): iterable
    {
        yield 'money action first' => [true];
        yield 'competing action first' => [false];
    }

    #[DataProvider('orders')]
    public function test_post_and_cancel_have_one_physical_terminal_outcome(bool $postFirst): void
    {
        $obligation = $this->correctionObligation();
        $intent = $this->createIntent($obligation);
        $post = $this->confirmationInput($intent);
        $cancel = ['schema' => 1, 'payout_intent_id' => $intent->id, 'expected_version' => 1,
            'confirmed_not_delivered' => true, 'reason' => 'Đã kiểm tra chưa giao tiền.'];
        $race = $this->race('post_cancel', $obligation, $this->spec($postFirst ? 'POST' : 'CANCEL', 'terminal-a', $postFirst ? $post : $cancel),
            $this->spec($postFirst ? 'CANCEL' : 'POST', 'terminal-b', $postFirst ? $cancel : $post));
        $this->assertSame($postFirst ? 'POSTED' : 'CANCELLED', $race['a']['result']['status']);
        $this->assertSame('REFUND_INTENT_FINALIZED', $race['b']['error_code']);
        $this->assertSame($postFirst ? '100000' : '0', $obligation->fresh()->paid_amount);
        $this->assertSame('0', $obligation->fresh()->reserved_amount);
        $this->assertSame($postFirst ? 1 : 0, RefundPayout::query()->count());
        $this->assertCommand('terminal-a', true);
        $this->assertCommand('terminal-b', false);
        $this->assertRace($race);
    }

    #[DataProvider('orders')]
    public function test_return_approval_and_collection_reject_the_other_stale_debt_and_cash_preview(bool $approvalFirst): void
    {
        $this->prepareCheckout();
        $resolution = $this->receiveReturn(Sale::query()->findOrFail($this->checkout()['document_id']));
        $other = $this->competitor();
        $input = $this->returnApprovalInput($resolution);
        $approvalActor = $approvalFirst ? $this->actor : $other;
        $approval = [...$input, 'preview_token' => app(PreviewReturnResolution::class)->handle($approvalActor, $input)['preview_token']];
        $collectActor = $approvalFirst ? $other : $this->actor;
        $collect = $this->confirmCollection($this->collectionInput('100000'), $collectActor);
        // The pending decision has no obligation yet; worker state uses this placeholder only for post-run evidence.
        $race = $this->race('approval_collect', null,
            $this->spec($approvalFirst ? 'APPROVE' : 'COLLECT', 'money-a', $approvalFirst ? $approval : $collect),
            $this->spec($approvalFirst ? 'COLLECT' : 'APPROVE', 'money-b', $approvalFirst ? $collect : $approval, $other));
        $this->assertSame($approvalFirst ? 'SETTLEMENT_PREVIEW_STALE' : 'REFUND_PREVIEW_STALE', $race['b']['error_code']);
        $this->assertSame($approvalFirst ? '1075000' : '1050000', $this->account()->balance);
        $this->assertSame($approvalFirst ? '250000' : '350000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertCommand('money-a', true);
        $this->assertCommand('money-b', false);
        $this->assertRace($race);
    }

    #[DataProvider('orders')]
    public function test_payout_and_begin_count_share_the_site_barrier_without_crossing_cash_close_guard(bool $postFirst): void
    {
        $obligation = $this->correctionObligation();
        $intent = $this->createIntent($obligation);
        $post = $this->confirmationInput($intent);
        $count = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'version' => Shift::query()->findOrFail($this->shift)->version];
        $countBefore = DB::table('stock_counts')->count();
        $race = $this->race('payout_count', $obligation, $this->spec($postFirst ? 'POST' : 'BEGIN_COUNT', 'count-a', $postFirst ? $post : $count),
            $this->spec($postFirst ? 'BEGIN_COUNT' : 'POST', 'count-b', $postFirst ? $count : $post));
        $moneyRole = $postFirst ? 'a' : 'b';
        $countRole = $postFirst ? 'b' : 'a';
        $this->assertSame('POSTED', $race[$moneyRole]['result']['status']);
        if ($postFirst) {
            $this->assertArrayHasKey('cash_count_id', $race[$countRole]['result']);
            $count = CashCount::query()->whereKey($race[$countRole]['result']['cash_count_id'])->firstOrFail();
            $this->assertSame('400000', $count->expected_amount);
        } else {
            $this->assertSame('CASH_COUNT_PENDING_OUTGOING', $race[$countRole]['error_code']);
        }
        $this->assertSame($countBefore + ($postFirst ? 1 : 0), DB::table('stock_counts')->count());
        $this->assertSame($postFirst ? 'COUNTING' : 'OPEN', $this->checkoutSession->fresh()->state);
        $this->assertCommand('count-'.$moneyRole, true);
        $this->assertCommand('count-'.$countRole, $postFirst);
        $this->assertRace($race);
    }

    public static function barrierChanges(): iterable
    {
        yield 'current write permission revoked' => ['REVOKE_REFUND_PAY', 'FORBIDDEN'];
        yield 'site money disabled' => ['DISABLE_PAYMENTS', 'PAYMENTS_SITE_NOT_ACTIVE'];
    }

    #[DataProvider('barrierChanges')]
    public function test_waiting_reservation_rechecks_current_permission_and_runtime_after_observed_site_wait(string $action, string $error): void
    {
        $obligation = $this->correctionObligation();
        $other = $this->competitor();
        $input = $this->intentFor($obligation, '80000', $other);
        $before = $this->rowDigests(['refund_obligations', 'refund_payout_intents', 'refund_payouts', 'cash_sessions', 'cash_events',
            'receivable_entries', 'customer_site_accounts', 'request_results', 'audit_logs', 'notification_events']);
        $race = $this->race('barrier_recheck', $obligation, $this->spec($action, 'control', []), $this->spec('CREATE', 'barrier-new-intent', $input, $other),
            ['competitor_role_id' => $other->roles()->sole()->id]);
        $this->assertSame($error, $race['b']['error_code']);
        $this->assertSame($before, $this->rowDigests(array_keys($before)));
        $this->assertCommand('barrier-new-intent', false);
        $this->assertRace($race);
    }

    public function test_repeatable_read_obligation_snapshot_keeps_pre_handover_state_during_commit(): void
    {
        $obligation = $this->correctionObligation();
        $intent = $this->createIntent($obligation);
        $race = $this->race('snapshot_post', $obligation, $this->spec('READ_OBLIGATION', 'readonly', []),
            $this->spec('POST', 'snapshot-post', $this->confirmationInput($intent)));
        $this->assertTrue($race['a']['snapshot_observed']);
        $this->assertSame(['0', '100000', '100000', 2], [$race['a']['result']['paid_amount'], $race['a']['result']['remaining_amount'],
            $race['a']['result']['reserved_amount'], $race['a']['result']['version']]);
        $this->assertSame(['100000', '0', 3], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount, $obligation->fresh()->version]);
        $this->assertCommand('readonly', false);
        $this->assertWorkers($race);
        $this->assertLedgersReconcile();
    }

    public function test_real_site_fk_upgrade_deadlock_retries_the_whole_reservation_without_double_hold(): void
    {
        $obligation = $this->correctionObligation();
        $other = $this->competitor();
        $race = $this->race('upgrade_retry', $obligation, $this->spec('CREATE', 'retry-a', $this->intentFor($obligation, '80000')),
            $this->spec('CREATE', 'retry-b', $this->intentFor($obligation, '80000', $other), $other));
        $winner = isset($race['a']['result']) ? 'a' : 'b';
        $loser = $winner === 'a' ? 'b' : 'a';
        $this->assertSame('PENDING_CONFIRMATION', $race[$winner]['result']['status']);
        $this->assertSame('REFUND_PREVIEW_STALE', $race[$loser]['error_code']);
        $this->assertContains(1213, array_column($race[$loser]['mysql_failures'], 'errno'));
        $this->assertGreaterThanOrEqual(2, $race[$loser]['claim_attempts']);
        $this->assertSame(1, DB::table('refund_payout_intents')->count());
        $this->assertSame(['80000', 2], [$obligation->fresh()->reserved_amount, $obligation->fresh()->version]);
        $this->assertCommand('retry-'.$winner, true);
        $this->assertCommand('retry-'.$loser, false);
        $this->assertWorkers($race);
        $this->assertLedgersReconcile();
    }

    private function correctionObligation(): RefundObligation
    {
        $this->prepareCheckout();
        $sale = app(PostSale::class)->handle($this->actor, 'race-retail-sale', $this->confirmCheckout($this->checkoutInput('400000', 'RETAIL')));
        $receipt = PaymentReceipt::query()->findOrFail($sale['receipt_id']);
        $correction = $this->createCorrection([...$this->correctionAmountInput($receipt, '500000'), 'recipient_reference' => 'Người mua race01']);
        $this->approveCorrection($correction);

        return RefundObligation::query()->sole();
    }

    private function competitor(): User
    {
        $actor = User::factory()->create();
        $role = Role::query()->create(['code' => 'refund-race-'.Str::uuid(), 'name' => 'Refund race actor', 'version' => 1]);
        $role->permissions()->sync(Permission::query()->pluck('id'));
        $actor->roles()->attach($role);
        $actor->sites()->attach($this->site);

        return $actor;
    }

    private function intentFor(RefundObligation $obligation, string $amount, ?User $actor = null): array
    {
        $input = $this->payoutIntentInput($obligation, $amount);

        return [...$input, 'preview_token' => app(PreviewRefundPayoutIntent::class)->handle($actor ?? $this->actor, $input)['preview_token']];
    }

    private function spec(string $action, string $key, array $input, ?User $actor = null): array
    {
        return ['action' => $action, 'key' => $key, 'input' => $input, 'actor_id' => ($actor ?? $this->actor)->id];
    }

    private function race(string $scenario, ?RefundObligation $obligation, array $a, array $b, array $extra = []): array
    {
        return (new RefundProcessHarness)->run($scenario, ['site_id' => $this->site->id, 'shift_id' => $this->shift,
            'account_id' => $this->account()->id, 'cash_session_id' => $this->checkoutSession->id,
            'obligation_id' => $obligation?->id, 'a' => $a, 'b' => $b, ...$extra]);
    }

    private function assertCommand(string $key, bool $committed): void
    {
        $this->assertSame($committed ? 1 : 0, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame($committed ? 2 : 0, AuditLog::query()->where('request_key', $key)->count());
        if ($committed) {
            $this->assertNotNull(RequestResult::query()->where('request_key', $key)->sole()->posted_at);
        }
    }

    private function assertRace(array $race): void
    {
        $this->assertNotNull($race['a']['contention']);
        $this->assertSame($race['b']['connection_id'], $race['a']['contention']['connection_id']);
        $this->assertContains($race['a']['contention']['kind'], ['REQUEST_CLAIM_WAIT', 'SITE_FOR_UPDATE_WAIT']);
        $this->assertWorkers($race);
        $this->assertLedgersReconcile();
    }

    private function assertWorkers(array $race): void
    {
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
            $this->assertSame(app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'), $outcome['clock_now']);
        }
    }
}
