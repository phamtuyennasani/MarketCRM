<?php

declare(strict_types=1);

namespace Tests\Concurrency\Payments\Checkout;

use App\Models\AuditLog;
use App\Models\CashCount;
use App\Models\CashEvent;
use App\Models\PaymentReceipt;
use App\Models\ReceivableEntry;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleSettlementSnapshot;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Sales\Actions\PreviewSale;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Payments\Checkout\CheckoutCommandTestCase;

final class CheckoutConcurrencyTest extends CheckoutCommandTestCase
{
    public function test_two_collectors_wait_on_actual_database_lock_then_reject_the_old_account_and_cash_preview(): void
    {
        $this->prepareCheckout('650000');
        $b = $this->competitor();
        $input = $this->collectionInput('700000');
        $parameters = $this->parameters('collect_collect',
            $this->spec('COLLECT', 'collect_collect-a', $this->confirmCollection($input)),
            $this->spec('COLLECT', 'collect_collect-b', $this->confirmCollection($input, $b), $b));
        $stockBefore = $this->rowDigests(['sales', 'sale_groups', 'sale_items', 'stock_events', 'stock_movements', 'stock_balances', 'sale_settlement_snapshots']);
        $race = (new CheckoutProcessHarness)->run('collect_collect', $parameters);
        $this->assertSame('650000', $race['a']['result']['retained_amount']);
        $this->assertSame('50000', $race['a']['result']['change_amount']);
        $this->assertSame('SETTLEMENT_PREVIEW_STALE', $race['b']['error_code']);
        $this->assertSame('0', $race['b']['after_site_lock']['debt']);
        $this->assertSame('650000', $race['b']['after_site_lock']['cash']);
        $this->assertSame('0', $this->account()->balance);
        $this->assertSame($stockBefore, $this->rowDigests(array_keys($stockBefore)));
        $this->assertSame(1, PaymentReceipt::query()->count());
        $this->assertCommandRows('collect_collect-a', true);
        $this->assertCommandRows('collect_collect-b', false);
        $this->assertRace($race);
    }

    public static function checkoutCollectionOrders(): array
    {
        return ['checkout first' => [true], 'collection first' => [false]];
    }

    #[DataProvider('checkoutCollectionOrders')]
    public function test_checkout_and_collection_cannot_silently_replace_confirmed_change(bool $checkoutFirst): void
    {
        $this->prepareCheckout();
        $b = $this->competitor();
        $scenario = $checkoutFirst ? 'checkout_collect' : 'collect_checkout';
        $aInput = $checkoutFirst ? $this->confirmCheckout($this->checkoutInput('1500000')) : $this->confirmCollection($this->collectionInput('1100000'));
        $bInput = $checkoutFirst ? $this->confirmCollection($this->collectionInput('1100000'), $b) : $this->confirmCheckout($this->checkoutInput('1500000'), $b);
        $race = (new CheckoutProcessHarness)->run($scenario, $this->parameters($scenario,
            $this->spec($checkoutFirst ? 'CHECKOUT' : 'COLLECT', $scenario.'-a', $aInput),
            $this->spec($checkoutFirst ? 'COLLECT' : 'CHECKOUT', $scenario.'-b', $bInput, $b)));
        $this->assertSame('100000', $race['a']['result']['change_amount']);
        $this->assertSame('SETTLEMENT_PREVIEW_STALE', $race['b']['error_code']);
        $this->assertSame('0', $race['b']['after_site_lock']['debt']);
        $this->assertSame($checkoutFirst ? '1400000' : '1000000', $race['b']['after_site_lock']['cash']);
        $this->assertSame($checkoutFirst ? 1 : 0, Sale::query()->count());
        $this->assertSame($checkoutFirst ? 1 : 0, SaleSettlementSnapshot::query()->count());
        $this->assertSame(1, PaymentReceipt::query()->count());
        $this->assertSame(1, CashEvent::query()->where('event_type', 'CUSTOMER_RECEIPT')->count());
        $this->assertSame(1, ReceivableEntry::query()->where('source_type', 'PAYMENT_RECEIPT')->count());
        $newCheckout = app(PreviewSale::class)->handle($b, $this->checkoutInput('1500000'));
        $this->assertSame('1100000', $newCheckout['settlement']['change_amount']);
        $this->assertCommandRows($scenario.'-a', true);
        $this->assertCommandRows($scenario.'-b', false);
        $this->assertRace($race);
    }

    public function test_same_collection_key_waits_and_replays_exactly_one_receipt_cash_event_and_entry(): void
    {
        $this->prepareCheckout();
        $input = $this->confirmCollection($this->collectionInput());
        $specification = $this->spec('COLLECT', 'collection-shared-key', $input);
        $race = (new CheckoutProcessHarness)->run('same_key', $this->parameters('same_key', $specification, $specification));
        $this->assertCommandResultSame($race['a']['result'], $race['b']['result']);
        $this->assertSame(1, PaymentReceipt::query()->count());
        $this->assertSame(1, CashEvent::query()->where('event_type', 'CUSTOMER_RECEIPT')->count());
        $this->assertSame(1, ReceivableEntry::query()->where('source_type', 'PAYMENT_RECEIPT')->count());
        $this->assertCommandRows('collection-shared-key', true);
        $this->assertRace($race);
    }

    public function test_real_site_fk_upgrade_deadlock_retries_the_entire_losing_command_then_rejects_its_stale_preview(): void
    {
        $this->prepareCheckout();
        $b = $this->competitor();
        $race = (new CheckoutProcessHarness)->run('upgrade_retry', $this->parameters('upgrade_retry',
            $this->spec('COLLECT', 'upgrade-retry-a', $this->confirmCollection($this->collectionInput('100000'))),
            $this->spec('COLLECT', 'upgrade-retry-b', $this->confirmCollection($this->collectionInput('100000'), $b), $b)));
        $winner = isset($race['a']['result']) ? 'a' : 'b';
        $loser = $winner === 'a' ? 'b' : 'a';
        $this->assertSame('100000', $race[$winner]['result']['retained_amount']);
        $this->assertSame('SETTLEMENT_PREVIEW_STALE', $race[$loser]['error_code']);
        $this->assertSame(1, $race[$winner]['claim_attempts']);
        $this->assertGreaterThanOrEqual(2, $race[$loser]['claim_attempts']);
        $this->assertContains(1213, array_column($race[$loser]['mysql_failures'], 'errno'));
        $this->assertSame('SELECT sites FOR UPDATE [bindings redacted]', $race[$loser]['mysql_failures'][0]['sql_shape']);
        $this->assertSame('900000', $this->account()->balance);
        $this->assertSame('100000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame(1, PaymentReceipt::query()->count());
        $this->assertSame(1, CashEvent::query()->where('event_type', 'CUSTOMER_RECEIPT')->count());
        $this->assertSame(1, ReceivableEntry::query()->where('source_type', 'PAYMENT_RECEIPT')->count());
        $this->assertCommandRows('upgrade-retry-'.$winner, true);
        $this->assertCommandRows('upgrade-retry-'.$loser, false);
        $this->assertWorkers($race);
        $this->assertLedgersReconcile();
    }

    public function test_checkout_preview_keeps_account_session_stock_and_split_in_one_snapshot_across_collection_commit(): void
    {
        $this->prepareCheckout();
        $b = $this->competitor();
        $account = $this->account();
        $session = $this->checkoutSession->fresh();
        $race = (new CheckoutProcessHarness)->run('preview_collection', $this->parameters('preview_collection',
            $this->spec('PREVIEW_CHECKOUT', 'preview-read-only', $this->checkoutInput('1500000')),
            $this->spec('COLLECT', 'preview-collection-b', $this->confirmCollection($this->collectionInput('1100000'), $b), $b)));
        $this->assertTrue($race['a']['snapshot_observed']);
        $money = $race['a']['result']['settlement'];
        $this->assertSame('1000000', $money['debt_before']);
        $this->assertSame('100000', $money['change_amount']);
        $this->assertSame($account->version, $money['account_version']);
        $this->assertSame($session->version, $money['cash_session_version']);
        $this->assertSame('100000', $race['b']['result']['change_amount']);
        $new = app(PreviewSale::class)->handle($this->actor, $this->checkoutInput('1500000'));
        $this->assertSame('0', $new['settlement']['debt_before']);
        $this->assertSame('1100000', $new['settlement']['change_amount']);
        $this->assertSame($account->version + 1, $new['settlement']['account_version']);
        $this->assertSame($session->version + 1, $new['settlement']['cash_session_version']);
        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(0, RequestResult::query()->where('request_key', 'preview-read-only')->count());
        $this->assertCommandRows('preview-collection-b', true);
        $this->assertWorkers($race);
        $this->assertLedgersReconcile();
    }

    public static function countOrders(): array
    {
        return ['money first' => [true], 'count first' => [false]];
    }

    #[DataProvider('countOrders')]
    public function test_core_count_cannot_cross_the_money_mode_barrier_while_collection_uses_the_same_site_lock(bool $moneyFirst): void
    {
        $this->prepareCheckout();
        $b = $this->competitor();
        $scenario = $moneyFirst ? 'collect_count' : 'count_collect';
        $countInput = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'version' => Shift::query()->findOrFail($this->shift)->version];
        $a = $this->spec($moneyFirst ? 'COLLECT' : 'BEGIN_COUNT', $scenario.'-a', $moneyFirst ? $this->confirmCollection($this->collectionInput()) : $countInput);
        $bSpec = $this->spec($moneyFirst ? 'BEGIN_COUNT' : 'COLLECT', $scenario.'-b', $moneyFirst ? $countInput : $this->confirmCollection($this->collectionInput(), $b), $b);
        $before = DB::table('stock_counts')->count();
        $race = (new CheckoutProcessHarness)->run($scenario, $this->parameters($scenario, $a, $bSpec));
        $countRole = $moneyFirst ? 'b' : 'a';
        $moneyRole = $moneyFirst ? 'a' : 'b';
        // B17 replaces the temporary money-mode blocker with an actual serial cash cutoff.
        $this->assertArrayHasKey('cash_count_id', $race[$countRole]['result']);
        $count = CashCount::query()->whereKey($race[$countRole]['result']['cash_count_id'])->firstOrFail();
        $this->assertSame($moneyFirst ? '500000' : '0', $count->expected_amount);
        if ($moneyFirst) {
            $this->assertSame('500000', $race[$moneyRole]['result']['retained_amount']);
        } else {
            $this->assertSame('SHIFT_COUNTING', $race[$moneyRole]['error_code']);
        }
        $this->assertSame($before + 1, DB::table('stock_counts')->count());
        $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shift)->status);
        $this->assertSame('COUNTING', $this->checkoutSession->fresh()->state);
        $this->assertCommandRows($scenario.'-'.$countRole, true);
        $this->assertCommandRows($scenario.'-'.$moneyRole, $moneyFirst);
        $this->assertRace($race);
    }

    public function test_collection_waiting_for_site_lock_checks_cash_readiness_again_before_posting(): void
    {
        $this->prepareCheckout();
        $b = $this->competitor();
        $before = $this->rowDigests(['payment_receipts', 'receipt_components', 'sale_settlement_snapshots', 'receivable_entries',
            'customer_site_accounts', 'cash_events', 'request_results', 'audit_logs', 'stock_events', 'stock_movements', 'stock_balances']);
        $race = (new CheckoutProcessHarness)->run('readiness_collection', $this->parameters('readiness_collection',
            $this->spec('SET_COUNTING', 'readiness-controller', []),
            $this->spec('COLLECT', 'readiness-collection-b', $this->confirmCollection($this->collectionInput(), $b), $b)));
        $this->assertSame('CASH_SESSION_COUNTING', $race['b']['error_code']);
        $this->assertSame('COUNTING', $race['b']['after_site_lock']['cash_state']);
        $this->assertSame($before, $this->rowDigests(array_keys($before)));
        $this->assertCommandRows('readiness-collection-b', false);
        $this->assertRace($race, reconcile: false);
    }

    private function competitor(): User
    {
        $actor = User::factory()->create();
        $actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $actor->sites()->attach($this->site);

        return $actor;
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function spec(string $action, string $key, array $input, ?User $actor = null): array
    {
        return ['action' => $action, 'actor_id' => ($actor ?? $this->actor)->id, 'key' => $key, 'input' => $input];
    }

    /** @param array<string,mixed> $a @param array<string,mixed> $b @return array<string,mixed> */
    private function parameters(string $scenario, array $a, array $b): array
    {
        return ['site_id' => $this->site->id, 'shift_id' => $this->shift, 'account_id' => $this->account()->id,
            'cash_session_id' => $this->checkoutSession->id, 'a' => $a, 'b' => $b];
    }

    private function assertCommandRows(string $key, bool $committed): void
    {
        $this->assertSame($committed ? 1 : 0, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame($committed ? 2 : 0, AuditLog::query()->where('request_key', $key)->count());
        if ($committed) {
            $request = RequestResult::query()->where('request_key', $key)->sole();
            $this->assertNotNull($request->posted_at);
            if ($request->operation === 'inventory.stock-count.begin') {
                $this->assertSame(0, PaymentReceipt::query()->where('request_result_id', $request->id)->count());
                $this->assertSame(1, CashCount::query()->where('begin_request_result_id', $request->id)->count());
            } else {
                $this->assertSame(1, PaymentReceipt::query()->where('request_result_id', $request->id)->count());
            }
        }
    }

    /** @param array<string,mixed> $race */
    private function assertRace(array $race, bool $reconcile = true): void
    {
        $this->assertNotNull($race['a']['contention']);
        $this->assertSame($race['b']['connection_id'], $race['a']['contention']['connection_id']);
        $this->assertContains($race['a']['contention']['kind'], ['REQUEST_CLAIM_WAIT', 'SITE_FOR_UPDATE_WAIT']);
        $this->assertWorkers($race);
        if ($reconcile) {
            $this->assertLedgersReconcile();
        }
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
}
