<?php

use App\Models\Permission;
use App\Models\ReceivableCutoverBatch;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Shifts\Actions\OpenShift;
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
        throw new RuntimeException('Invalid role.');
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
    $spec = $parameters[$role];
    $worker = new WorkerContext(dirname($argv[1]), $role, $scenario, $parameters);
    $actor = User::query()->findOrFail($spec['actor_id']);
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $failures = [];
    $attempts = 0;
    $contention = null;
    $afterSite = null;
    $state = static fn (): array => ['batch_state' => ReceivableCutoverBatch::query()->findOrFail($parameters['batch_id'])->state,
        'batch_version' => ReceivableCutoverBatch::query()->findOrFail($parameters['batch_id'])->version];
    $initial = $state();
    DB::connection()->getPdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ObservedStatement::class,
        [static function (int $errno, string $sql) use (&$failures): void {
            $failures[] = ['errno' => $errno, 'sql_shape' => str_contains($sql, '`sites`') ? 'sites [bindings redacted]' : 'statement [bindings redacted]'];
        }]]);
    $observeWait = static function () use ($worker, &$contention): void {
        $worker->signal('winner_ready');
        $competitor = (int) $worker->waitFor('competitor_connection', 20);
        $deadline = microtime(true) + 15;
        do {
            foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                if ((int) $process->Id !== $competitor) {
                    continue;
                }
                $sql = strtolower($process->Info ?? '');
                $kind = str_starts_with($sql, 'insert into `request_results`') ? 'REQUEST_CLAIM_WAIT'
                    : (str_contains($sql, '`sites`') && str_contains($sql, 'for update') ? 'SITE_FOR_UPDATE_WAIT'
                        : (str_contains($sql, '`calendar_locks`') && str_contains($sql, 'for update') ? 'CALENDAR_FOR_UPDATE_WAIT' : null));
                if ($kind !== null) {
                    $contention = ['connection_id' => $competitor, 'kind' => $kind, 'mysql_state' => $process->State ?? ''];

                    return;
                }
            }
            usleep(10000); // Poll an observed server condition; elapsed time never selects the winner.
        } while (microtime(true) < $deadline);
        throw new RuntimeException('Competitor did not reach a real lock wait.');
    };
    if ($scenario !== 'upgrade_retry' && $role === 'b') {
        $worker->waitFor('winner_ready', 20);
        $worker->signal('competitor_connection', $connectionId);
    }
    $watch = true;
    DB::listen(static function (QueryExecuted $query) use ($role, $scenario, $worker, $observeWait, $state, &$watch, &$attempts, &$afterSite): void {
        if ($query->connectionName !== 'mysql') {
            return;
        }
        if (str_starts_with(strtolower($query->sql), 'insert into `request_results`')) {
            $attempts++;
            if ($scenario === 'upgrade_retry' && $attempts === 1) {
                $worker->barrier('claims_inserted');
            }
        }
        if ($watch && str_contains($query->sql, '`sites`') && (str_contains(strtolower($query->sql), 'for update') || str_contains(strtolower($query->sql), 'share'))) {
            $watch = false;
            $afterSite = $state();
            if ($role === 'a' && $scenario !== 'upgrade_retry') {
                $observeWait();
            }
        }
    });
    try {
        $result = match ($spec['action']) {
            'FREEZE' => app(FreezeLegacy::class)->handle($actor, $spec['key'], $spec['input']),
            'ACTIVATE' => app(ActivateCutover::class)->handle($actor, $spec['key'], $spec['input']),
            'OPEN' => app(OpenShift::class)->handle($actor, $spec['key'], $spec['input']),
            'REVOKE' => DB::transaction(static function () use ($parameters): array {
                // A shared Site blocker permits the real command claim, then proves its UPDATE wait.
                Site::query()->whereKey($parameters['site_id'])->sharedLock()->firstOrFail();
                Role::query()->whereKey($parameters['competitor_role_id'])->firstOrFail()->permissions()
                    ->detach(Permission::query()->where('code', 'payments.cutover.manage')->sole());

                return ['permission_revoked' => true];
            }),
            default => throw new RuntimeException('Unknown action.'),
        };
        $outcome = ['result' => $result];
    } catch (DomainError $error) {
        $outcome = ['error_code' => $error->errorCode, 'status' => $error->httpStatus];
    } catch (AuthorizationException) {
        $outcome = ['error_code' => 'FORBIDDEN', 'status' => 403];
    }
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode([...$outcome, 'pid' => getmypid(), 'connection_id' => $connectionId,
        'actor_id' => $actor->id, 'site_id' => $parameters['site_id'], 'action' => $spec['action'], 'request_key' => $spec['key'],
        'initial' => $initial, 'after_site_lock' => $afterSite, 'final' => $state(), 'contention' => $contention, 'claim_attempts' => $attempts,
        'mysql_failures' => $failures, 'worker_sha256' => hash_file('sha256', __FILE__),
        'isolation' => DB::selectOne('SELECT @@transaction_isolation AS value')->value, 'transaction_level' => DB::transactionLevel(),
        'report_transaction_level' => DB::connection('mysql_report')->transactionLevel(),
        'foreign_key_checks' => (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS value')->value], JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    fwrite(STDERR, 'Cutover worker failed: '.$error::class.' at '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
    exit(1);
}
