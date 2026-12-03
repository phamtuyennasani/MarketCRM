<?php

use App\Models\Lot;
use App\Models\User;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Services\LotValuationProcessor;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Concurrency\WorkerContext;
use Tests\Unit\Shared\FrozenClock;

require dirname(__DIR__, 4).'/vendor/autoload.php';
try {
    $config = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $role = $argv[2];
    $scenario = $config['scenario'];
    $parameters = $config['parameters'];
    if (! in_array($role, ['a', 'b'], true) || ! in_array($scenario, ['price', 'same_request', 'old_version', 'expired_lease'], true) || ! in_array($config['schema_profile'], ['core', 'full'], true)) {
        throw new RuntimeException('Invalid valuation worker intent.');
    }
    putenv('CRM_SCHEMA_PROFILE='.$config['schema_profile']);
    $_ENV['CRM_SCHEMA_PROFILE'] = $config['schema_profile'];
    $_SERVER['CRM_SCHEMA_PROFILE'] = $config['schema_profile'];
    $app = require dirname(__DIR__, 4).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'mysql', 'database.connections.mysql' => $config['connection'], 'database.connections.mysql_report' => $config['report_connection'],
        'crm.test_databases' => $config['test_databases'], 'crm.test_hosts' => $config['test_hosts']]);
    DB::purge('mysql');
    DB::purge('mysql_report');
    app(TestDatabaseGuard::class)->assertSafe();
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($config['clock_now'])));
    Queue::fake();
    $worker = new WorkerContext(dirname($argv[1]), $role, 'valuation', $parameters);
    $connection = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $contention = null;
    $initial = null;
    $first = true;
    DB::listen(function (QueryExecuted $event) use ($worker, $role, $scenario, &$first, &$contention, &$initial): void {
        if ($role !== 'a' || ! $first) {
            return;
        }
        $sql = strtolower($event->sql);
        if (in_array($scenario, ['old_version', 'expired_lease'], true)) {
            if ($event->connectionName !== 'mysql_report' || ! str_contains($sql, 'stock_movements') || ! str_starts_with($sql, 'select')) {
                return;
            }
            $first = false;
            $initial = ['snapshot_open' => DB::connection('mysql_report')->transactionLevel(), 'sql' => $sql];
            $worker->signal('captured');
            $worker->waitFor('b_finished', 30);

            return;
        }
        $table = $scenario === 'price' ? 'lots' : 'lot_valuation_requests';
        if ($event->connectionName !== 'mysql' || ! str_contains($sql, chr(96).$table.chr(96)) || ! str_contains($sql, 'for update')) {
            return;
        }
        $first = false;
        $initial = ['transaction_level' => DB::transactionLevel(), 'sql' => $sql];
        $worker->signal('locked');
        $other = (int) $worker->waitFor('b_connection', 30);
        $deadline = microtime(true) + 20;
        do {
            foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                $pending = strtolower($process->Info ?? '');
                if ((int) $process->Id === $other && str_contains($pending, chr(96).$table.chr(96)) && str_contains($pending, 'for update')) {
                    $contention = ['connection_id' => $other, 'sql' => $pending, 'state' => $process->State];

                    return;
                }
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('No real MySQL row-lock contention observed.');
    });
    $actor = User::query()->findOrFail($parameters['actor_id']);
    if ($role === 'b') {
        if (in_array($scenario, ['old_version', 'expired_lease'], true)) {
            $worker->waitFor('captured', 30);
        } else {
            $worker->waitFor('locked', 30);
            $worker->signal('b_connection', $connection);
        }
    }
    try {
        if ($scenario === 'price') {
            $outcome = ['result' => app(PostLotCostVersion::class)->handle($actor, $parameters['lot_id'], 'valuation-race-'.$role,
                ['site_id' => $parameters['site_id'], 'version' => $parameters['version'], 'unit_cost' => $role === 'a' ? '10000' : '12000', 'reason' => 'Concurrent price acknowledgement'])];
        } else {
            $id = $parameters['request_id'];
            if ($role === 'b' && $scenario === 'old_version') {
                $lot = Lot::query()->findOrFail($parameters['lot_id']);
                $new = app(PostLotCostVersion::class)->handle($actor, $lot->id, 'valuation-newer-price',
                    ['site_id' => $parameters['site_id'], 'version' => $lot->version, 'unit_cost' => '12000', 'reason' => 'New price while old job reads']);
                $id = $new['valuation_request_id'];
            }
            if ($role === 'b' && $scenario === 'expired_lease') {
                app()->instance(Clock::class, new FrozenClock((new DateTimeImmutable($config['clock_now']))->modify('+121 seconds')));
            }
            $outcome = ['processed' => app(LotValuationProcessor::class)->handle($id), 'request_id' => $id];
        }
    } catch (DomainError $error) {
        $outcome = ['error_code' => $error->errorCode];
    }
    if ($role === 'b' && in_array($scenario, ['old_version', 'expired_lease'], true)) {
        $worker->signal('b_finished');
    }
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode([...$outcome, 'pid' => getmypid(), 'connection_id' => $connection, 'schema_profile' => config('crm.schema_profile'),
        'isolation' => DB::selectOne('SELECT @@transaction_isolation AS value')->value, 'transaction_level' => DB::transactionLevel(),
        'initial' => $initial, 'contention' => $contention], JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    fwrite(STDERR, $error::class.': '.$error->getMessage().PHP_EOL);
    exit(1);
}
