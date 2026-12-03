<?php

namespace Tests\Concurrency\Payments\Cutover;

use App\Models\AuditLog;
use App\Models\CashSession;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Shift;
use App\Models\SitePaymentSetting;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Payments\Cutover\CutoverCommandTestCase;

final class CutoverConcurrencyTest extends CutoverCommandTestCase
{
    public static function orders(): iterable
    {
        yield 'cutover first' => [true];
        yield 'opening first' => [false];
    }

    #[DataProvider('orders')]
    public function test_freeze_and_stock_open_have_one_serialized_winner(bool $freezeFirst): void
    {
        $this->stock();
        $this->prepareCutover();
        $this->closeLegacy();
        $freeze = $this->freezeInput();
        $period = $this->nextCutoverPeriod();
        $open = ['site_id' => $this->site->id, 'business_period_id' => $period];
        $race = $this->race('freeze_open', $this->spec($freezeFirst ? 'FREEZE' : 'OPEN', 'cutover-race-a', $freezeFirst ? $freeze : $open),
            $this->spec($freezeFirst ? 'OPEN' : 'FREEZE', 'cutover-race-b', $freezeFirst ? $open : $freeze));
        $this->assertSame($freezeFirst ? 'LEGACY_FROZEN' : 'OPEN', $race['a']['result'][$freezeFirst ? 'state' : 'status']);
        $this->assertSame($freezeFirst ? 'PAYMENTS_LEGACY_FROZEN' : 'CUTOVER_LEGACY_SHIFT_OPEN', $race['b']['error_code']);
        $this->assertSame($freezeFirst ? 'LEGACY_FROZEN' : 'PREPARING', $this->batch->fresh()->state);
        $this->assertSame($freezeFirst ? 0 : 1, Shift::query()->where('status', 'OPEN')->count());
        $this->assertCommand('cutover-race-a', true);
        $this->assertCommand('cutover-race-b', false);
        $this->assertRace($race);
    }

    #[DataProvider('orders')]
    public function test_activate_and_public_cash_open_observe_mode_only_after_calendar_and_site(bool $activateFirst): void
    {
        $this->stock();
        $this->prepareCutover();
        $this->closeLegacy();
        $this->freezeCutover();
        $period = $this->nextCutoverPeriod();
        $activate = $this->activateInput($period);
        $open = ['site_id' => $this->site->id, 'business_period_id' => $period, 'opening' => ['opening_amount' => '0', 'cash_source_ids' => []]];
        $race = $this->race('activate_open', $this->spec($activateFirst ? 'ACTIVATE' : 'OPEN', 'activation-race-a', $activateFirst ? $activate : $open),
            $this->spec($activateFirst ? 'OPEN' : 'ACTIVATE', 'activation-race-b', $activateFirst ? $open : $activate));
        if ($activateFirst) {
            $this->assertSame('ACTIVE', $race['a']['result']['state']);
            $this->assertSame('STOCK_AND_CASH', $race['b']['result']['operating_mode']);
            $this->assertSame('0', $race['b']['result']['cash_session']['posted_balance']);
        } else {
            $this->assertSame('PAYMENTS_LEGACY_FROZEN', $race['a']['error_code']);
            $this->assertSame('ACTIVE', $race['b']['result']['state']);
        }
        $this->assertSame($activateFirst ? 1 : 0, CashSession::query()->count());
        $this->assertSame('ACTIVE', $this->batch->fresh()->state);
        $this->assertCommand('activation-race-a', $activateFirst);
        $this->assertCommand('activation-race-b', true);
        $this->assertRace($race);
    }

    public function test_two_distinct_activation_keys_create_one_epoch_and_one_atomic_transition(): void
    {
        $this->stock();
        $this->prepareCutover();
        $this->closeLegacy();
        $this->freezeCutover();
        $input = $this->activateInput($this->nextCutoverPeriod());
        $race = $this->race('activation_cap', $this->spec('ACTIVATE', 'activate-a', $input), $this->spec('ACTIVATE', 'activate-b', $input));
        $this->assertSame('ACTIVE', $race['a']['result']['state']);
        $this->assertSame('CUTOVER_VERSION_CONFLICT', $race['b']['error_code']);
        $this->assertSame($race['a']['result']['activation_epoch_id'], SitePaymentSetting::query()->whereKey($this->site->id)->sole()->activation_epoch_id);
        $this->assertSame(3, $this->batch->fresh()->version);
        $this->assertCommand('activate-a', true);
        $this->assertCommand('activate-b', false);
        $this->assertRace($race);
    }

    public function test_real_native_fk_lock_upgrade_deadlock_retries_without_a_second_activation(): void
    {
        $this->stock();
        $this->prepareCutover();
        $this->closeLegacy();
        $this->freezeCutover();
        $input = $this->activateInput($this->nextCutoverPeriod());
        $race = $this->race('upgrade_retry', $this->spec('ACTIVATE', 'activation-upgrade-a', $input), $this->spec('ACTIVATE', 'activation-upgrade-b', $input));
        $successes = array_values(array_filter($race, fn ($row) => isset($row['result'])));
        $errors = array_values(array_filter($race, fn ($row) => isset($row['error_code'])));
        $this->assertCount(1, $successes);
        $this->assertCount(1, $errors);
        $this->assertSame('CUTOVER_VERSION_CONFLICT', $errors[0]['error_code']);
        $this->assertContains(1213, array_column([...$race['a']['mysql_failures'], ...$race['b']['mysql_failures']], 'errno'));
        $this->assertGreaterThanOrEqual(3, $race['a']['claim_attempts'] + $race['b']['claim_attempts']);
        $this->assertSame(1, RequestResult::query()->whereIn('request_key', ['activation-upgrade-a', 'activation-upgrade-b'])->count());
        $this->assertSame(3, $this->batch->fresh()->version);
        $this->assertRace($race, false);
    }

    public function test_permission_revocation_during_actual_site_wait_is_rechecked_and_rolls_back_claim(): void
    {
        $this->stock();
        $this->prepareCutover();
        $this->closeLegacy();
        $this->freezeCutover();
        $input = $this->activateInput($this->nextCutoverPeriod());
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->where('code', 'payments.cutover.manage')->sole());
        $actor = User::factory()->create();
        $actor->roles()->attach($role);
        $actor->sites()->attach($this->site);
        $race = $this->race('revoke_wait', $this->spec('REVOKE', 'revoke-cutover', []), $this->spec('ACTIVATE', 'activation-revoked', $input, $actor), ['competitor_role_id' => $role->id]);
        $this->assertSame('SITE_FOR_UPDATE_WAIT', $race['a']['contention']['kind']);
        $this->assertSame('FORBIDDEN', $race['b']['error_code']);
        $this->assertSame('LEGACY_FROZEN', $this->batch->fresh()->state);
        $this->assertFalse(SitePaymentSetting::query()->whereKey($this->site->id)->sole()->enabled);
        $this->assertCommand('activation-revoked', false);
        $this->assertRace($race);
    }

    private function spec(string $action, string $key, array $input, ?User $actor = null): array
    {
        return ['action' => $action, 'key' => $key, 'input' => $input, 'actor_id' => ($actor ?? $this->actor)->id];
    }

    private function race(string $scenario, array $a, array $b, array $extra = []): array
    {
        return (new CutoverProcessHarness)->run($scenario, ['site_id' => $this->site->id, 'batch_id' => $this->batch->id, 'a' => $a, 'b' => $b, ...$extra]);
    }

    private function assertCommand(string $key, bool $committed): void
    {
        $this->assertSame($committed ? 1 : 0, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame($committed ? 2 : 0, AuditLog::query()->where('request_key', $key)->count());
    }

    private function assertRace(array $race, bool $observedWait = true): void
    {
        if ($observedWait) {
            $this->assertSame($race['b']['connection_id'], $race['a']['contention']['connection_id']);
        }
        $this->assertNotSame($race['a']['pid'], $race['b']['pid']);
        $this->assertNotSame($race['a']['connection_id'], $race['b']['connection_id']);
        foreach ($race as $row) {
            $this->assertSame('READ-COMMITTED', $row['isolation']);
            $this->assertSame(1, $row['foreign_key_checks']);
            $this->assertSame(0, $row['transaction_level']);
            $this->assertSame(0, $row['report_transaction_level']);
            $this->assertSame($this->site->id, $row['site_id']);
            $this->assertSame(hash_file('sha256', __DIR__.'/worker.php'), $row['worker_sha256']);
        }
        foreach (['crm:reconcile-inventory', 'crm:reconcile-receivables', 'crm:reconcile-settlement-corrections', 'crm:reconcile-refunds', 'crm:reconcile-cash'] as $command) {
            $this->artisan($command)->assertSuccessful();
        }
    }
}
