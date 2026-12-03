<?php

declare(strict_types=1);

use App\Models\CashSession;
use App\Models\CustomerSiteAccount;
use App\Models\Permission;
use App\Models\RefundObligation;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Inventory\StockCountCommands;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\CashClose\Actions\CancelCashFundMovement;
use App\Modules\Payments\CashClose\Actions\ConfirmCashFundMovement;
use App\Modules\Payments\CashClose\Actions\CreateCashFundMovement;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\ReleaseRetainedCash;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\CancelPayoutIntent;
use App\Modules\Payments\Refunds\Actions\CreatePayoutIntent;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Services\RefundObligationState;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Payments\Checkout\ObservedStatement;
use Tests\Support\Concurrency\WorkerContext;
use Tests\Unit\Shared\FrozenClock;

require dirname(__DIR__, 4).'/vendor/autoload.php';

try {
    $configuration = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $role = $argv[2];
    if (! in_array($role, ['a', 'b'], true)) {
        throw new RuntimeException('Invalid cash movement worker role.');
    }
    $app = require dirname(__DIR__, 4).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'],
        'database.connections.mysql_report' => $configuration['report_connection'], 'crm.schema_profile' => 'full', 'payments.enabled' => true,
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    DB::purge('mysql_report');
    app(TestDatabaseGuard::class)->assertSafe();
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($configuration['clock_now'])));
    DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $parameters = $configuration['parameters'];
    $scenario = $configuration['scenario'];
    $worker = new WorkerContext(dirname($argv[1]), $role, $scenario, $parameters);
    $specification = $parameters[$role];
    $actor = User::query()->findOrFail($specification['actor_id']);
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $worker->signal('connection_'.$role, $connectionId);
    $state = static function () use ($parameters): array {
        $account = CustomerSiteAccount::query()->findOrFail($parameters['account_id']);
        $cash = CashSession::query()->findOrFail($parameters['cash_session_id']);

        return ['debt' => $account->balance, 'account_version' => $account->version, 'account_sequence' => $account->last_sequence,
            'cash' => $cash->posted_balance, 'cash_version' => $cash->version, 'cash_sequence' => $cash->last_sequence, 'cash_state' => $cash->state, 'obligation' => ($parameters['obligation_id'] === null ? null : RefundObligation::query()->whereKey($parameters['obligation_id'])->firstOrFail()->only(['paid_amount', 'remaining_amount', 'reserved_amount', 'version', 'status']))];
    };
    $initial = $state();
    $afterSite = null;
    $contention = null;
    $snapshotObserved = false;
    $claimAttempts = 0;
    $mysqlFailures = [];
    $accountLockOrders = [];
    DB::listen(static function (QueryExecuted $query) use (&$accountLockOrders): void {
        if ($query->connectionName === 'mysql' && str_contains($query->sql, '`customer_site_accounts`')
            && str_contains(strtolower($query->sql), 'order by `id`') && str_contains(strtolower($query->sql), 'for update')) {
            $accountLockOrders[] = array_values(array_filter($query->bindings, static fn ($v): bool => is_string($v)
                && preg_match('/\A[0-9a-f-]{36}\z/D', $v) === 1));
        }
    });
    DB::connection()->getPdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ObservedStatement::class,
        [static function (int $errno, string $sql) use (&$mysqlFailures): void {
            $mysqlFailures[] = ['errno' => $errno, 'sql_shape' => str_contains($sql, '`sites`') && str_contains(strtolower($sql), 'for update')
                ? 'SELECT sites FOR UPDATE [bindings redacted]' : 'OTHER [bindings redacted]'];
        }]]);
    $hold = static function () use ($worker, &$contention): void {
        $worker->signal('winner_ready');
        $competitor = (int) $worker->waitFor('competitor_connection', 20);
        $deadline = microtime(true) + 15;
        do {
            foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                if ((int) $process->Id !== $competitor) {
                    continue;
                }
                $sql = strtolower($process->Info ?? '');
                $kind = null;
                if (str_starts_with($sql, 'insert into `request_results`')) {
                    $kind = 'REQUEST_CLAIM_WAIT';
                } elseif (str_contains($sql, '`sites`') && str_contains($sql, 'for update')) {
                    $kind = 'SITE_FOR_UPDATE_WAIT';
                }
                if ($kind !== null) {
                    // Do not retain PROCESSLIST SQL: request INSERT includes the encrypted preview token.
                    $contention = ['connection_id' => $competitor, 'kind' => $kind, 'mysql_state' => $process->State ?? '',
                        'sql_shape' => $kind === 'REQUEST_CLAIM_WAIT' ? 'INSERT request_results [bindings redacted]' : 'SELECT sites FOR UPDATE [bindings redacted]'];

                    return;
                }
            }
            usleep(10000); // Poll the observed DB condition; never choose a winner by elapsed sleep.
        } while (microtime(true) < $deadline);
        throw new RuntimeException('The competing worker did not reach an actual claim/Site lock wait.');
    };

    if ($scenario === 'upgrade_retry') {
        DB::listen(static function (QueryExecuted $query) use ($worker, $state, &$claimAttempts, &$afterSite): void {
            if ($query->connectionName !== 'mysql') {
                return;
            }
            if (str_starts_with(strtolower($query->sql), 'insert into `request_results`')) {
                $claimAttempts++;
                if ($claimAttempts === 1) {
                    // Both real claims now hold their FK shared lock on the same Site.
                    // Their real business Site lock upgrades cause server deadlock detection.
                    $worker->barrier('first_claim');
                }
            }
            if (str_contains($query->sql, '`sites`') && str_contains(strtolower($query->sql), 'for update')) {
                $afterSite = $state();
            }
        });
    } elseif ($scenario === 'snapshot_post') {
        if ($role === 'a') {
            $watch = true;
            DB::listen(static function (QueryExecuted $query) use ($worker, &$watch, &$snapshotObserved): void {
                if ($watch && $query->connectionName === 'mysql_report' && str_contains($query->sql, '`refund_obligations`')) {
                    $watch = false;
                    $worker->signal('winner_ready');
                    $worker->waitFor('writer_committed', 20);
                    $snapshotObserved = true;
                }
            });
        } else {
            $worker->waitFor('winner_ready', 20);
        }
    } else {
        if ($role === 'b') {
            $worker->waitFor('winner_ready', 20);
            $worker->signal('competitor_connection', $connectionId);
        }
        $watch = true;
        DB::listen(static function (QueryExecuted $query) use ($role, $hold, $state, &$watch, &$afterSite): void {
            if ($watch && $query->connectionName === 'mysql' && str_contains($query->sql, '`sites`') && str_contains(strtolower($query->sql), 'for update')) {
                $watch = false;
                $afterSite = $state();
                if ($role === 'a') {
                    $hold();
                }
            }
        });
    }

    try {
        $result = match ($specification['action']) {
            'APPROVE' => app(ApproveReturnResolution::class)->handle($actor, $specification['key'], $specification['input']),
            'CREATE' => app(CreatePayoutIntent::class)->handle($actor, $specification['key'], $specification['input']),
            'POST' => app(PostRefundPayout::class)->handle($actor, $specification['key'], $specification['input']),
            'CANCEL' => app(CancelPayoutIntent::class)->handle($actor, $specification['key'], $specification['input']),
            'COLLECT' => app(CollectDebt::class)->handle($actor, $specification['key'], $specification['input']),
            'READ_OBLIGATION' => app(ReadSnapshot::class)->run(fn () => app(RefundObligationState::class)->read($parameters['obligation_id'])->current),
            'BEGIN_COUNT' => app(StockCountCommands::class)->begin($actor, $specification['key'], $specification['input']),
            'HANDOVER_RECEIVE' => app(ReceiveCashHandover::class)->handle($actor, $specification['key'], $specification['input']),
            'RETAINED_RELEASE' => app(ReleaseRetainedCash::class)->handle($actor, $specification['key'], $specification['input']),
            'FUNDING' => app(FundCashSession::class)->handle($actor, $specification['key'], $specification['input']),
            'MOVEMENT_CREATE' => app(CreateCashFundMovement::class)->handle($actor, $specification['key'], $specification['input']),
            'MOVEMENT_CONFIRM' => app(ConfirmCashFundMovement::class)->handle($actor, $specification['key'], $specification['input']),
            'MOVEMENT_CANCEL' => app(CancelCashFundMovement::class)->handle($actor, $specification['key'], $specification['input']),
            'REVOKE_CASH_REMIT', 'REVOKE_REFUND_PAY', 'DISABLE_PAYMENTS' => DB::transaction(static function () use ($parameters, $specification): array {
                Site::query()->whereKey($parameters['site_id'])->lockForUpdate()->firstOrFail();
                if (in_array($specification['action'], ['REVOKE_CASH_REMIT', 'REVOKE_REFUND_PAY'], true)) {
                    Role::query()->whereKey($parameters['competitor_role_id'])->firstOrFail()->permissions()
                        ->detach(Permission::query()->where('code', $specification['action'] === 'REVOKE_CASH_REMIT' ? 'cash.remit' : 'refund.pay')->sole());
                } else {
                    // Test-only readiness transition, preserving the real M08 setting tuple CHECK.
                    DB::table('site_payment_settings')->where('site_id', $parameters['site_id'])->update(['enabled' => false,
                        'activation_epoch_id' => null, 'activated_by' => null, 'activated_at' => null]);
                }

                return ['barrier_change' => $specification['action']];
            }),
            default => throw new RuntimeException('Unknown cash movement worker action.'),
        };
        if ($scenario === 'snapshot_post' && $role === 'b') {
            $worker->signal('writer_committed');
        }
        // Tokens are capabilities for a confirmed input and must never enter retained evidence.
        unset($result['preview_token']);
        $outcome = ['result' => $result];
    } catch (DomainError $error) {
        $outcome = ['error_code' => $error->errorCode, 'status' => $error->httpStatus];
    } catch (AuthorizationException) {
        $outcome = ['error_code' => 'FORBIDDEN', 'status' => 403];
    }
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode([...$outcome, 'pid' => getmypid(),
        'connection_id' => $connectionId, 'actor_id' => $actor->id, 'site_id' => $parameters['site_id'], 'action' => $specification['action'],
        'request_key' => $specification['key'] ?? null, 'initial' => $initial, 'after_site_lock' => $afterSite, 'final' => $state(),
        'contention' => $contention, 'snapshot_observed' => $snapshotObserved, 'claim_attempts' => $claimAttempts,
        'mysql_failures' => $mysqlFailures, 'account_lock_orders' => $accountLockOrders, 'schema_profile' => config('crm.schema_profile'),
        'clock_now' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'), 'worker_sha256' => hash_file('sha256', __FILE__),
        'isolation' => DB::selectOne('SELECT @@transaction_isolation AS value')->value,
        'transaction_level' => DB::transactionLevel(), 'report_transaction_level' => DB::connection('mysql_report')->transactionLevel(),
        'foreign_key_checks' => (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS value')->value], JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    // Domain failures are handled above. Unexpected errors are reported without input, bindings or credentials.
    fwrite(STDERR, 'Cash movement worker failed: '.$error::class.' at '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
    exit(1);
}
