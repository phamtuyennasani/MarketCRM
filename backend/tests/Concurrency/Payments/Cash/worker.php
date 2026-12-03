<?php

use App\Models\CashSession;
use App\Models\User;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Cash\Queries\CashReconciliation;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\CashOpeningCommand;
use Tests\Support\Concurrency\WorkerContext;

require dirname(__DIR__, 4).'/vendor/autoload.php';

try {
    $configuration = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $role = $argv[2];
    if (! in_array($role, ['a', 'b'], true)) {
        throw new RuntimeException('Invalid cash worker role.');
    }
    $app = require dirname(__DIR__, 4).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'],
        'database.connections.mysql_report' => $configuration['connection'], 'crm.schema_profile' => 'full', 'payments.enabled' => true,
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    DB::purge('mysql_report');
    app(TestDatabaseGuard::class)->assertSafe();
    $parameters = $configuration['parameters'];
    $scenario = $configuration['scenario'];
    $worker = new WorkerContext(dirname($argv[1]), $role, 'cash', $parameters);
    $key = 'cash-race-'.$scenario.'-'.$role;
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $worker->signal('connection_'.$role, $connectionId);
    $loadedWorkerHash = hash_file('sha256', __FILE__);
    $observed = false;
    $contentionKind = null;
    $snapshotObserved = false;
    $ready = null;
    if ($role === 'a' && $scenario === 'snapshot_fund') {
        $watch = true;
        DB::listen(function (QueryExecuted $query) use ($worker, &$watch, &$snapshotObserved): void {
            if (! $watch || $query->connectionName !== 'mysql_report' || ! str_contains($query->sql, 'cash_sources')) {
                return;
            }
            $watch = false;
            $worker->signal('winner_ready');
            $worker->waitFor('fund_committed', 20);
            $snapshotObserved = true;
        });
    } elseif ($role === 'a') {
        $hold = function (mixed $metadata = true) use ($worker, $parameters, $scenario, &$observed, &$contentionKind): void {
            $worker->signal('winner_ready', $metadata);
            $competitor = (int) $worker->waitFor('competitor_connection', 20);
            $deadline = microtime(true) + 15;
            $seen = [];
            do {
                foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                    $sql = strtolower($process->Info ?? '');
                    if ((int) $process->Id === $competitor) {
                        $key = ($process->State ?? '').'|'.$sql;
                        if (! isset($seen[$key])) {
                            $seen[$key] = true;
                            $worker->record('competitor_mysql_state', ['connection_id' => $competitor, 'state' => $process->State ?? '', 'sql' => $sql]);
                        }
                    }
                    if ((int) $process->Id === $competitor) {
                        if (str_contains($sql, 'for update') && (str_contains($sql, 'sites') || str_contains($sql, 'calendar_locks'))) {
                            $observed = true;
                            $contentionKind = str_contains($sql, 'calendar_locks') ? 'CALENDAR_FOR_UPDATE' : 'SITE_FOR_UPDATE';

                            return;
                        }
                        // The FK claim requests a real sites.PRIMARY shared
                        // lock before it can reach the handler's FOR UPDATE.
                        // Local read-only P_S proof links this worker pair to
                        // the exact S -> X wait on the intended site row.
                        if ($scenario !== 'opening_opening' && str_starts_with($sql, 'insert into `request_results`')
                            && str_contains($sql, "'".$parameters['site_id']."'") && str_contains($sql, "'cash-race-".$scenario."-b'")
                            && (int) $process->Time >= 1) {
                            $observed = true;
                            $contentionKind = 'SITE_FK_DURING_REQUEST_CLAIM';

                            return;
                        }
                    }
                }
                usleep(10000);
            } while (microtime(true) < $deadline);
            throw new RuntimeException('No actual competing MySQL site/calendar lock was observed.');
        };
        if ($scenario === 'opening_fund') {
            Event::listen('eloquent.created: '.CashSession::class, fn (CashSession $session) => $hold(['cash_session_id' => $session->id,
                'shift_id' => $session->shift_id, 'site_id' => $session->site_id, 'version' => 1]));
        } else {
            $watch = true;
            $table = $scenario === 'opening_opening' ? 'calendar_locks' : 'sites';
            DB::listen(function (QueryExecuted $query) use ($hold, $table, &$watch): void {
                if ($watch && str_contains($query->sql, '`'.$table.'`') && str_contains(strtolower($query->sql), 'for update')) {
                    $watch = false;
                    $hold();
                }
            });
        }
    } else {
        $ready = $worker->waitFor('winner_ready', 20);
        $worker->signal('competitor_connection', $connectionId);
    }
    $actor = User::query()->findOrFail($parameters['actor_id']);
    $open = fn () => app(CashOpeningCommand::class)->handle($actor, $key, $parameters['site_id'], $parameters['period_id'],
        ['opening_amount' => $parameters['opening_amount'], 'cash_source_ids' => [$parameters['source_id']]]);
    $fundInput = $scenario === 'opening_fund' && $role === 'b'
        ? $ready
        : ($parameters['fund_input'] ?? []);
    $fund = fn () => app(FundCashSession::class)->handle($actor, $key, [...$fundInput, 'cash_source_id' => $parameters['source_id']]);
    try {
        $result = match ($scenario) {
            'opening_opening' => $open(),
            'opening_fund' => $role === 'a' ? $open() : $fund(),
            'fund_opening' => $role === 'a' ? $fund() : $open(),
            'fund_fund' => $fund(),
            'snapshot_fund' => $role === 'a' ? app(CashReconciliation::class)->reconcile() : $fund(),
            default => throw new RuntimeException('Unknown cash race.'),
        };
        $outcome = ['result' => $result];
        if ($scenario === 'snapshot_fund' && $role === 'b') {
            $worker->signal('fund_committed');
        }
    } catch (DomainError $error) {
        $outcome = ['error_code' => $error->errorCode, 'status' => $error->httpStatus];
    }
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode([...$outcome,
        'connection_id' => $connectionId, 'contention_observed' => $observed, 'snapshot_observed' => $snapshotObserved,
        'worker_sha256' => $loadedWorkerHash,
        'contention_kind' => $contentionKind,
        'transaction_level' => DB::transactionLevel(), 'report_transaction_level' => DB::connection('mysql_report')->transactionLevel(), 'schema_profile' => config('crm.schema_profile')], JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    if (isset($worker)) {
        file_put_contents($worker->directory.'/'.$role.'.private-error.log', $error::class.': '.$error->getMessage());
    }
    fwrite(STDERR, 'Cash worker failed.'.PHP_EOL);
    exit(1);
}
