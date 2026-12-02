<?php

use App\Models\GoodsReceipt;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\User;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Shifts\Actions\CloseShift;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Support\Concurrency\WorkerContext;
use Tests\Unit\Shared\FrozenClock;

require dirname(__DIR__, 4).'/vendor/autoload.php';

try {
    $configuration = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $role = $argv[2];
    $profile = $configuration['schema_profile'];
    $scenario = $configuration['scenario'];
    if (! in_array($profile, ['core', 'full'], true)
        || ! in_array($scenario, ['sale_then_begin', 'begin_then_sale', 'receive_then_begin', 'begin_then_receive', 'two_close_keys'], true)
        || ! in_array($role, ['a', 'b'], true)) {
        throw new RuntimeException('Invalid stock-count worker profile/scenario/role.');
    }
    putenv('CRM_SCHEMA_PROFILE='.$profile);
    $_ENV['CRM_SCHEMA_PROFILE'] = $profile;
    $_SERVER['CRM_SCHEMA_PROFILE'] = $profile;
    $app = require dirname(__DIR__, 4).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    if (config('crm.schema_profile') !== $profile) {
        throw new RuntimeException('Stock-count worker schema profile differs; clear configuration cache.');
    }
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'],
        'database.connections.mysql_report' => $configuration['report_connection'],
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    DB::purge('mysql_report');
    app(TestDatabaseGuard::class)->assertSafe();
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($configuration['clock_now'])));
    $parameters = $configuration['parameters'];
    $worker = new WorkerContext(dirname($argv[1]), $role, 'stock-counts', $parameters);
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $worker->record('worker_started', ['process_id' => getmypid(), 'connection_id' => $connectionId, 'monotonic_ns' => hrtime(true)]);
    $watch = true;
    $initial = null;
    $siteRead = null;
    $contention = null;
    $snapshot = fn (): array => ['shift_status' => Shift::query()->findOrFail($parameters['shift_id'])->status,
        'shift_version' => Shift::query()->findOrFail($parameters['shift_id'])->version,
        'count_status' => StockCount::query()->where('shift_id', $parameters['shift_id'])->value('status'),
        'qty' => StockBalance::query()->where('location_id', $parameters['location_id'])->sum('qty'),
        'sales' => Sale::query()->count(), 'receipts' => GoodsReceipt::query()->count(), 'snapshots' => ShiftCloseSnapshot::query()->count()];
    DB::listen(function (QueryExecuted $query) use ($worker, $role, &$watch, &$initial, &$siteRead, &$contention, $snapshot): void {
        $sql = strtolower($query->sql);
        if (! str_contains($sql, '`sites`') || ! str_contains($sql, 'for update')) {
            return;
        }
        if ($role === 'b' && $siteRead === null) {
            $siteRead = ['sql' => $sql, 'bindings' => $query->bindings, ...$snapshot()];
        }
        if ($role !== 'a' || ! $watch) {
            return;
        }
        $watch = false;
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('A must hold Site in the actual command transaction.');
        }
        $initial = ['sql' => $sql, 'bindings' => $query->bindings, ...$snapshot()];
        $worker->record('site_lock_acquired', ['monotonic_ns' => hrtime(true), 'bindings' => $query->bindings]);
        $worker->signal('site_locked');
        $competitor = (int) $worker->waitFor('competitor_connection');
        $deadline = microtime(true) + 10;
        do {
            foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                $pending = strtolower($process->Info ?? '');
                $isClaim = preg_match('/^insert\s+into\s+`?request_results`?\s/i', $pending) === 1;
                $isSite = str_contains($pending, '`sites`') && str_contains($pending, 'for update');
                if ((int) $process->Id === $competitor && ($isClaim || $isSite)) {
                    $contention = ['connection_id' => $competitor, 'sql' => $pending, 'state' => $process->State,
                        'wait_kind' => $isSite ? 'site-select' : 'site-foreign-key'];
                    $worker->record('mysql_contention_observed', ['connection_id' => $competitor, 'state' => $process->State,
                        'wait_kind' => $contention['wait_kind'], 'monotonic_ns' => hrtime(true)]);

                    return;
                }
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('Competitor did not wait on Site or its request-result foreign key in MySQL.');
    });
    if ($role === 'b') {
        $worker->waitFor('site_locked');
        $worker->record('competitor_started_after_site_lock', ['monotonic_ns' => hrtime(true)]);
        $worker->signal('competitor_connection', $connectionId);
    }
    $actor = User::query()->findOrFail($parameters['actor_id']);
    $key = 'race-count-'.$scenario.'-'.$role;
    $sale = ($scenario === 'sale_then_begin' && $role === 'a') || ($scenario === 'begin_then_sale' && $role === 'b');
    $receive = ($scenario === 'receive_then_begin' && $role === 'a') || ($scenario === 'begin_then_receive' && $role === 'b');
    try {
        if ($scenario === 'two_close_keys') {
            $result = app(CloseShift::class)->handle($actor, $parameters['shift_id'], $key, $parameters['close_input']);
        } elseif ($sale) {
            $result = app(PostSale::class)->handle($actor, $key, $parameters['sale_input']);
        } elseif ($receive) {
            $result = app(ReceiveGoods::class)->handle($actor, $parameters['plan_id'], $key, $parameters['receive_input']);
        } else {
            $result = app(BeginStockCount::class)->handle($actor, $key, $parameters['begin_input']);
        }
        $outcome = ['result' => $result];
    } catch (DomainError $error) {
        $outcome = ['error_code' => $error->errorCode, 'status' => $error->httpStatus, 'details' => $error->details];
    }
    $worker->record('command_finished', ['result' => isset($outcome['result']) ? 'committed' : 'rolled_back', 'monotonic_ns' => hrtime(true), 'transaction_level' => DB::transactionLevel()]);
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode([...$outcome, 'connection_id' => $connectionId, 'process_id' => getmypid(),
        'initial' => $initial, 'site_read' => $siteRead, 'contention' => $contention,
        'schema_profile' => $profile, 'clock_now' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'),
        'transaction_level' => DB::transactionLevel(), 'isolation' => DB::selectOne('SELECT @@transaction_isolation AS value')->value], JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    fwrite(STDERR, $error::class.': '.$error->getMessage().PHP_EOL);
    exit(1);
}
