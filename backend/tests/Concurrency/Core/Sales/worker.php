<?php

use App\Models\OpeningBalance;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Inventory\Sources\StockSourceRegistry;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Core\Sales\FixtureStockSourceResolver;
use Tests\Support\Concurrency\WorkerContext;
use Tests\Unit\Shared\FrozenClock;

require dirname(__DIR__, 4).'/vendor/autoload.php';

try {
    $configuration = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $role = $argv[2];
    $profile = $configuration['schema_profile'];
    $scenario = $configuration['scenario'];
    if (! in_array($profile, ['core', 'full'], true)
        || ! in_array($scenario, ['same_key', 'last_quantity', 'export_then_sale', 'sale_then_export', 'older_arrival', 'sale_during_opening'], true)
        || ! in_array($role, $scenario === 'sale_during_opening' ? ['a', 'b', 'c'] : ['a', 'b'], true)) {
        throw new RuntimeException('Invalid Sales worker profile/scenario/role.');
    }
    putenv('CRM_SCHEMA_PROFILE='.$profile);
    $_ENV['CRM_SCHEMA_PROFILE'] = $profile;
    $_SERVER['CRM_SCHEMA_PROFILE'] = $profile;
    $app = require dirname(__DIR__, 4).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    if (config('crm.schema_profile') !== $profile) {
        throw new RuntimeException('Sales worker schema profile differs; clear configuration cache.');
    }
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'],
        'database.connections.mysql_report' => $configuration['report_connection'],
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    DB::purge('mysql_report');
    app(TestDatabaseGuard::class)->assertSafe();
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($configuration['clock_now'])));
    $parameters = $configuration['parameters'];
    $worker = new WorkerContext(dirname($argv[1]), $role, 'sales', $parameters);
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $worker->record('worker_started', ['process_id' => getmypid(), 'connection_id' => $connectionId, 'monotonic_ns' => hrtime(true)]);
    $watch = true;
    $initial = null;
    $siteRead = null;
    $contention = null;
    $independentSale = null;
    $snapshot = function () use ($parameters, $scenario): array {
        $siteId = $scenario === 'sale_during_opening' ? $parameters['opening_site_id'] : $parameters['site_id'];

        return ['site_id' => $siteId, 'opening_status' => Site::query()->findOrFail($siteId)->opening_status,
            'sales' => Sale::count(), 'primary_qty' => StockBalance::query()->where('location_id', $parameters['location_id'])->sum('qty'),
            'shift_status' => Shift::query()->findOrFail($parameters['shift_id'])->status,
            'opening_document_status' => isset($parameters['opening_id']) ? OpeningBalance::query()->findOrFail($parameters['opening_id'])->status : null];
    };
    DB::listen(function (QueryExecuted $query) use ($worker, $role, $scenario, &$watch, &$initial, &$siteRead, &$contention, &$independentSale, $snapshot): void {
        $sql = strtolower($query->sql);
        if (! str_contains($sql, '`sites`') || ! str_contains($sql, 'for update')) {
            return;
        }
        if ($role !== 'a' && $siteRead === null) {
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
                        'wait_kind' => $isSite ? 'site-select' : ($scenario === 'same_key' ? 'request-key' : 'site-foreign-key')];
                    $worker->record('mysql_contention_observed', ['connection_id' => $competitor, 'state' => $process->State,
                        'wait_kind' => $contention['wait_kind'], 'monotonic_ns' => hrtime(true)]);
                    if ($scenario === 'sale_during_opening') {
                        // The sale on A must COMMIT while this transaction still
                        // holds B and the other OPENING is actually blocked in MySQL.
                        $independentSale = $worker->waitFor('independent_sale_committed');
                        $worker->record('independent_sale_seen_while_site_locked', ['document_id' => $independentSale['document_id'], 'monotonic_ns' => hrtime(true)]);
                        if (Sale::query()->whereKey($independentSale['document_id'])->count() !== 1 || DB::transactionLevel() < 1) {
                            throw new RuntimeException('Independent sale did not commit before the opening lock was released.');
                        }
                    }

                    return;
                }
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('Competitor did not contend on the held request key or Site in MySQL.');
    });
    if ($role === 'b') {
        $worker->waitFor('site_locked');
        $worker->record('competitor_started_after_site_lock', ['monotonic_ns' => hrtime(true)]);
        $worker->signal('competitor_connection', $connectionId);
    } elseif ($role === 'c') {
        $worker->waitFor('site_locked');
    }
    $actorId = $role === 'b' && $scenario === 'last_quantity' ? $parameters['second_actor_id'] : $parameters['actor_id'];
    $actor = User::query()->findOrFail($actorId);
    $key = 'race-sales-'.$scenario.($scenario === 'same_key' ? '' : '-'.$role);
    $fixture = ($scenario === 'export_then_sale' && $role === 'a') || ($scenario === 'sale_then_export' && $role === 'b')
        || ($scenario === 'older_arrival' && $role === 'a');
    try {
        if ($scenario === 'sale_during_opening' && $role !== 'c') {
            $openingId = $role === 'a' ? $parameters['opening_id'] : $parameters['second_opening_id'];
            $result = app(PostOpeningBalance::class)->handle($actor, $key, ['opening_balance_id' => $openingId, 'version' => 1]);
            if ($role === 'a') {
                $opened = app(OpenShift::class)->handle($actor, $key.'-open-shift', ['site_id' => $parameters['opening_site_id'], 'business_period_id' => $parameters['period_id']]);
                $result['opened_shift_id'] = $opened['document_id'];
            }
        } elseif ($fixture) {
            $lines = $parameters['fixture_lines'];
            $sites = array_values(array_unique(array_column($lines, 'site_id')));
            sort($sites, SORT_STRING);
            app(StockSourceRegistry::class)->register('SALES_RACE_FIXTURE', new FixtureStockSourceResolver($parameters['fixture_id'], $actor->id, $sites, $lines));
            $context = new CommandContext($actor->id, 'test.sales.stock-fixture', $key, $parameters['site_id']);
            $result = app(CommandRunner::class)->run($context, ['source_id' => $parameters['fixture_id'], 'lines' => $lines],
                function () use ($actor, $sites, $lines, $parameters, $context): array {
                    Site::query()->whereIn('id', $sites)->orderBy('id')->lockForUpdate()->get();
                    $event = app(PostStockEvent::class)->post($actor, 'ADJUSTMENT', 'SALES_RACE_FIXTURE', $parameters['fixture_id'], $context->requestKey, $lines);
                    $result = ['document_id' => $parameters['fixture_id'], 'stock_event_id' => $event->id, 'test_fixture_only' => true];
                    app(AuditWriter::class)->record($context, 'test.sales.stock-fixture.posted', after: $result, documentId: $parameters['fixture_id']);

                    return $result;
                }, fn () => app(Access::class)->authorize($actor, 'stock.view', $parameters['site_id']));
        } else {
            $input = $role === 'b' && $scenario === 'last_quantity' ? $parameters['second_input'] : $parameters['input'];
            $result = app(PostSale::class)->handle($actor, $key, $input);
            if ($role === 'c') {
                if (DB::transactionLevel() !== 0) {
                    throw new RuntimeException('Independent sale must be committed before signaling.');
                }
                $worker->record('independent_sale_committed', ['document_id' => $result['document_id'], 'monotonic_ns' => hrtime(true)]);
                $worker->signal('independent_sale_committed', $result);
            }
        }
        $outcome = ['result' => $result];
    } catch (DomainError $error) {
        $outcome = ['error_code' => $error->errorCode, 'status' => $error->httpStatus, 'details' => $error->details];
    }
    $worker->record('command_finished', ['result' => isset($outcome['result']) ? 'committed' : 'rolled_back', 'monotonic_ns' => hrtime(true), 'transaction_level' => DB::transactionLevel()]);
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode([...$outcome, 'connection_id' => $connectionId,
        'process_id' => getmypid(),
        'initial' => $initial, 'site_read' => $siteRead, 'contention' => $contention, 'independent_sale' => $independentSale,
        'schema_profile' => $profile, 'clock_now' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'),
        'transaction_level' => DB::transactionLevel(), 'isolation' => DB::selectOne('SELECT @@transaction_isolation AS value')->value], JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    fwrite(STDERR, $error::class.': '.$error->getMessage().PHP_EOL);
    exit(1);
}
