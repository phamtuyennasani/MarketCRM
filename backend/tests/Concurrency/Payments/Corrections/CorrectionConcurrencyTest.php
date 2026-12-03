<?php

declare(strict_types=1);

namespace Tests\Concurrency\Payments\Corrections;

use App\Models\AuditLog;
use App\Models\CashCount;
use App\Models\CustomerSiteAccount;
use App\Models\PaymentReceipt;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\SettlementCorrection;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Corrections\Actions\PreviewCorrectionApproval;
use App\Modules\Payments\Corrections\Actions\PreviewSettlementCorrection;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionReconciliation;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Payments\Corrections\CorrectionsCommandTestCase;

final class CorrectionConcurrencyTest extends CorrectionsCommandTestCase
{
    public function test_two_same_base_approvals_have_one_tip_and_the_loser_leaves_no_claim_audit_or_outbox(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $b = $this->competitor();
        $aSource = $this->createCorrection($this->correctionAmountInput($receipt, '200000'), 'same-base-request-a');
        $bSource = $this->createCorrection($this->correctionAmountInput($receipt, '250000'), 'same-base-request-b');
        $race = $this->race('same_base', $this->spec('APPROVE', 'same-base-a', $this->approvalFor($aSource)),
            $this->spec('APPROVE', 'same-base-b', $this->approvalFor($bSource, $b), $b));
        $this->assertSame('POSTED', $race['a']['result']['status']);
        $this->assertSame('CORRECTION_SOURCE_VERSION_CONFLICT', $race['b']['error_code']);
        $this->assertSame('800000', $this->account()->balance);
        $this->assertSame('200000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame('PENDING_APPROVAL', $bSource->refresh()->status);
        $this->assertSame(1, DB::table('settlement_correction_postings')->count());
        $this->assertSame(1, DB::table('notification_events')->where('type', 'settlement-correction.posted')->count());
        $this->assertCommandRows('same-base-a', true);
        $this->assertCommandRows('same-base-b', false);
        $this->assertRace($race);
    }

    public function test_same_approval_key_waits_then_replays_one_marker_effect_entry_and_notification(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $spec = $this->spec('APPROVE', 'same-approval-key', $this->approvalFor($source));
        $race = $this->race('same_key', $spec, $spec);
        $this->assertCommandResultSame($race['a']['result'], $race['b']['result']);
        foreach (['settlement_correction_postings', 'settlement_correction_account_effects'] as $table) {
            $this->assertSame(1, DB::table($table)->count());
        }
        $this->assertSame(1, DB::table('receivable_entries')->where('settlement_correction_id', $source->id)->count());
        $this->assertSame(1, DB::table('notification_events')->where('type', 'settlement-correction.posted')->count());
        $this->assertCommandRows('same-approval-key', true);
        $this->assertRace($race);
    }

    public static function orders(): iterable
    {
        yield 'correction first' => [true];
        yield 'competitor first' => [false];
    }

    #[DataProvider('orders')]
    public function test_approval_and_rejection_have_one_terminal_outcome(bool $approveFirst): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $b = $this->competitor();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $reject = ['schema' => 1, 'correction_id' => $source->id, 'expected_version' => 1, 'reason' => 'Chứng cứ không phù hợp.'];
        $a = $this->spec($approveFirst ? 'APPROVE' : 'REJECT', 'decision-a', $approveFirst ? $this->approvalFor($source) : $reject);
        $bSpec = $this->spec($approveFirst ? 'REJECT' : 'APPROVE', 'decision-b', $approveFirst ? $reject : $this->approvalFor($source, $b), $b);
        $race = $this->race('approve_reject', $a, $bSpec);
        $this->assertSame($approveFirst ? 'POSTED' : 'REJECTED', $race['a']['result']['status']);
        $this->assertSame('CORRECTION_STATE_INVALID', $race['b']['error_code']);
        $this->assertSame($approveFirst ? '800000' : '700000', $this->account()->balance);
        $this->assertSame($approveFirst ? 1 : 0, DB::table('settlement_correction_postings')->count());
        $this->assertSame(1, DB::table('notification_events')->where('type', $approveFirst ? 'settlement-correction.posted' : 'settlement-correction.rejected')->count());
        $this->assertCommandRows('decision-a', true);
        $this->assertCommandRows('decision-b', false);
        $this->assertRace($race);
    }

    #[DataProvider('orders')]
    public function test_correction_and_collection_cannot_post_the_other_account_cash_preview(bool $correctionFirst): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $b = $this->competitor();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $a = $this->spec($correctionFirst ? 'APPROVE' : 'COLLECT', 'money-a', $correctionFirst ? $this->approvalFor($source) : $this->confirmCollection($this->collectionInput('100000')));
        $bSpec = $this->spec($correctionFirst ? 'COLLECT' : 'APPROVE', 'money-b', $correctionFirst ? $this->confirmCollection($this->collectionInput('100000'), $b) : $this->approvalFor($source, $b), $b);
        $race = $this->race('correction_collect', $a, $bSpec);
        $this->assertSame($correctionFirst ? 'SETTLEMENT_PREVIEW_STALE' : 'CORRECTION_PREVIEW_STALE', $race['b']['error_code']);
        $this->assertSame($correctionFirst ? '800000' : '600000', $this->account()->balance);
        $this->assertSame($correctionFirst ? '200000' : '400000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame($correctionFirst ? 1 : 2, PaymentReceipt::query()->count());
        $this->assertCommandRows('money-a', true);
        $this->assertCommandRows('money-b', false);
        $this->assertRace($race);
    }

    public function test_inverse_customer_swaps_lock_the_same_account_order_and_reject_old_balances(): void
    {
        $aReceipt = $this->prepareCorrectionReceipt(correctDebt: '1000000');
        $b = $this->competitor();
        $bInput = [...$this->collectionInput('200000'), 'customer_id' => $this->correctCustomer?->id];
        $bResult = app(CollectDebt::class)->handle($this->actor, 'inverse-original-b', $this->confirmCollection($bInput));
        $bReceipt = PaymentReceipt::query()->whereKey($bResult['receipt_id'])->firstOrFail();
        $aSource = $this->createCorrection($this->correctionCustomerInput($aReceipt, '100000'), 'inverse-request-a');
        $bSource = $this->createCorrection([...$this->correctionCustomerInput($bReceipt, '100000'), 'correct_customer_id' => $this->customer->id], 'inverse-request-b');
        $race = $this->race('inverse_customers', $this->spec('APPROVE', 'inverse-a', $this->approvalFor($aSource)),
            $this->spec('APPROVE', 'inverse-b', $this->approvalFor($bSource, $b), $b));
        $this->assertSame('POSTED', $race['a']['result']['status']);
        $this->assertSame('CORRECTION_PREVIEW_STALE', $race['b']['error_code']);
        $this->assertSame('800000', $this->account()->balance);
        $this->assertSame('700000', CustomerSiteAccount::query()->where('customer_id', $this->correctCustomer?->id)->where('site_id', $this->site->id)->sole()->balance);
        $ids = CustomerSiteAccount::query()->where('site_id', $this->site->id)->orderBy('id')->pluck('id')->all();
        foreach ($race as $outcome) {
            $this->assertContains($ids, $outcome['account_lock_orders']);
        }
        $this->assertSame(2, DB::table('settlement_correction_account_effects')->count());
        $this->assertCommandRows('inverse-a', true);
        $this->assertCommandRows('inverse-b', false);
        $this->assertRace($race);
    }

    public function test_report_snapshot_keeps_prior_root_split_and_accounts_during_approval_commit(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $b = $this->competitor();
        $input = $this->correctionAmountInput($receipt, '250000');
        $race = $this->race('preview_approval', $this->spec('PREVIEW_REQUEST', 'readonly-preview', $input),
            $this->spec('APPROVE', 'preview-approval', $this->approvalFor($source, $b), $b));
        $this->assertTrue($race['a']['snapshot_observed']);
        $this->assertSame(1, $race['a']['result']['source_version']);
        $this->assertSame('300000', $race['a']['result']['before']['retained']);
        $this->assertSame('250000', $race['a']['result']['after']['retained']);
        $this->assertSame('700000', $race['a']['result']['account_effects'][0]['balance_before']);
        $fresh = app(PreviewSettlementCorrection::class)->handle($this->actor, $this->correctionAmountInput($receipt, '250000'));
        $this->assertSame(2, $fresh['source_version']);
        $this->assertSame('200000', $fresh['before']['retained']);
        $this->assertSame('800000', $fresh['account_effects'][0]['balance_before']);
        $this->assertCommandRows('readonly-preview', false);
        $this->assertCommandRows('preview-approval', true);
        $this->assertWorkers($race);
        $this->assertClean();
    }

    #[DataProvider('orders')]
    public function test_core_count_and_correction_share_site_barrier_and_never_cross_cash_mode(bool $correctionFirst): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $b = $this->competitor();
        $count = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'version' => Shift::query()->whereKey($this->shift)->firstOrFail()->version];
        $a = $this->spec($correctionFirst ? 'APPROVE' : 'BEGIN_COUNT', 'count-a', $correctionFirst ? $this->approvalFor($source) : $count);
        $bSpec = $this->spec($correctionFirst ? 'BEGIN_COUNT' : 'APPROVE', 'count-b', $correctionFirst ? $count : $this->approvalFor($source, $b), $b);
        $before = DB::table('stock_counts')->count();
        $race = $this->race('correction_count', $a, $bSpec);
        $countRole = $correctionFirst ? 'b' : 'a';
        $moneyRole = $correctionFirst ? 'a' : 'b';
        $this->assertArrayHasKey('cash_count_id', $race[$countRole]['result']);
        $count = CashCount::query()->whereKey($race[$countRole]['result']['cash_count_id'])->firstOrFail();
        $this->assertSame($correctionFirst ? '200000' : '300000', $count->expected_amount);
        if ($correctionFirst) {
            $this->assertSame('POSTED', $race[$moneyRole]['result']['status']);
        } else {
            $this->assertSame('SHIFT_COUNTING', $race[$moneyRole]['error_code']);
            $this->assertSame('PENDING_APPROVAL', $source->fresh()->status);
        }
        $this->assertSame($before + 1, DB::table('stock_counts')->count());
        $this->assertSame('COUNTING', Shift::query()->whereKey($this->shift)->firstOrFail()->status);
        $this->assertSame('COUNTING', $this->checkoutSession->fresh()->state);
        $this->assertCommandRows('count-'.$countRole, true);
        $this->assertCommandRows('count-'.$moneyRole, $correctionFirst);
        $this->assertRace($race);
    }

    public static function barrierChanges(): iterable
    {
        yield 'write ACL revoked' => ['REVOKE_CORRECT', 'FORBIDDEN'];
        yield 'payment runtime disabled' => ['DISABLE_PAYMENTS', 'PAYMENTS_SITE_NOT_ACTIVE'];
    }

    #[DataProvider('barrierChanges')]
    public function test_waiting_approval_rechecks_write_acl_and_site_runtime_after_actual_database_wait(string $action, string $expected): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $b = $this->competitor();
        $bSpec = $this->spec('APPROVE', 'barrier-approval', $this->approvalFor($source, $b), $b);
        $before = $this->rowDigests(['cash_sessions', 'cash_events', 'receivable_entries', 'customer_site_accounts', 'payment_receipts', 'receipt_components',
            'settlement_corrections', 'settlement_correction_postings', 'settlement_correction_account_effects', 'settlement_correction_segments',
            'request_results', 'audit_logs', 'notification_events']);
        $race = $this->race('barrier_recheck', $this->spec($action, 'barrier-control', []), $bSpec,
            ['competitor_role_id' => $b->roles()->sole()->id]);
        $this->assertSame($expected, $race['b']['error_code']);
        $this->assertSame($before, $this->rowDigests(array_keys($before)));
        $this->assertCommandRows('barrier-approval', false);
        $this->assertRace($race);
    }

    public function test_observed_site_fk_upgrade_deadlock_retries_whole_approval_without_duplicate_money_or_obligation(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $b = $this->competitor();
        $aSource = $this->createCorrection($this->correctionAmountInput($receipt), 'retry-request-a');
        $bSource = $this->createCorrection($this->correctionAmountInput($receipt, '250000'), 'retry-request-b');
        $race = $this->race('upgrade_retry', $this->spec('APPROVE', 'retry-a', $this->approvalFor($aSource)),
            $this->spec('APPROVE', 'retry-b', $this->approvalFor($bSource, $b), $b));
        $winner = isset($race['a']['result']) ? 'a' : 'b';
        $loser = $winner === 'a' ? 'b' : 'a';
        $this->assertSame('POSTED', $race[$winner]['result']['status']);
        $this->assertSame('CORRECTION_SOURCE_VERSION_CONFLICT', $race[$loser]['error_code']);
        $this->assertContains(1213, array_column($race[$loser]['mysql_failures'], 'errno'));
        $this->assertGreaterThanOrEqual(2, $race[$loser]['claim_attempts']);
        $this->assertSame(1, DB::table('settlement_correction_postings')->count());
        $this->assertSame(1, DB::table('settlement_correction_account_effects')->count());
        $this->assertSame(0, DB::table('refund_obligations')->count());
        $this->assertSame(1, DB::table('notification_events')->where('type', 'settlement-correction.posted')->count());
        $this->assertCommandRows('retry-'.$winner, true);
        $this->assertCommandRows('retry-'.$loser, false);
        $this->assertWorkers($race);
        $this->assertClean();
    }

    private function competitor(): User
    {
        $actor = User::factory()->create();
        $role = Role::query()->create(['code' => 'correction-race-'.Str::uuid(), 'name' => 'Correction race scoped actor', 'version' => 1]);
        $role->permissions()->sync(Permission::query()->pluck('id'));
        $actor->roles()->attach($role);
        $actor->sites()->attach($this->site);

        return $actor;
    }

    /** @return array<string,mixed> */
    private function approvalFor(SettlementCorrection $source, ?User $actor = null): array
    {
        $actor ??= $this->actor;
        $input = $this->approvalInput($source);

        return [...$input, 'preview_token' => app(PreviewCorrectionApproval::class)->handle($actor, $input)['preview_token']];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function spec(string $action, string $key, array $input, ?User $actor = null): array
    {
        return ['action' => $action, 'key' => $key, 'input' => $input, 'actor_id' => ($actor ?? $this->actor)->id];
    }

    /** @param array<string,mixed> $a @param array<string,mixed> $b @param array<string,mixed> $extra @return array<string,mixed> */
    private function race(string $scenario, array $a, array $b, array $extra = []): array
    {
        return (new CorrectionProcessHarness)->run($scenario, ['site_id' => $this->site->id, 'shift_id' => $this->shift,
            'account_id' => $this->account()->id, 'cash_session_id' => $this->checkoutSession->id, 'a' => $a, 'b' => $b, ...$extra]);
    }

    private function assertCommandRows(string $key, bool $committed): void
    {
        $this->assertSame($committed ? 1 : 0, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame($committed ? 2 : 0, AuditLog::query()->where('request_key', $key)->count());
        if ($committed) {
            $this->assertNotNull(RequestResult::query()->where('request_key', $key)->sole()->posted_at);
        }
    }

    /** @param array<string,mixed> $race */
    private function assertRace(array $race): void
    {
        $this->assertNotNull($race['a']['contention']);
        $this->assertSame($race['b']['connection_id'], $race['a']['contention']['connection_id']);
        $this->assertContains($race['a']['contention']['kind'], ['REQUEST_CLAIM_WAIT', 'SITE_FOR_UPDATE_WAIT']);
        $this->assertWorkers($race);
        $this->assertClean();
    }

    /** @param array<string,mixed> $race */
    private function assertWorkers(array $race): void
    {
        $this->assertNotSame($race['a']['pid'], $race['b']['pid']);
        $this->assertNotSame($race['a']['connection_id'], $race['b']['connection_id']);
        foreach ($race as $outcome) {
            $this->assertSame('full', $outcome['schema_profile']);
            $this->assertSame($this->site->id, $outcome['site_id']);
            $this->assertSame('READ-COMMITTED', $outcome['isolation']);
            $this->assertSame(1, $outcome['foreign_key_checks']);
            $this->assertSame(0, $outcome['transaction_level']);
            $this->assertSame(0, $outcome['report_transaction_level']);
            $this->assertSame(hash_file('sha256', __DIR__.'/worker.php'), $outcome['worker_sha256']);
            $this->assertSame(app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'), $outcome['clock_now']);
        }
    }

    private function assertClean(): void
    {
        $this->assertTrue(app(SettlementCorrectionReconciliation::class)->reconcile()['ok']);
        $this->assertSame(0, DB::table('settlement_corrections')->where('status', 'POSTING')->count());
        $this->assertSame(0, DB::table('settlement_correction_segments')->where('status', 'POSTING')->count());
        $this->assertLedgersReconcile();
    }
}
