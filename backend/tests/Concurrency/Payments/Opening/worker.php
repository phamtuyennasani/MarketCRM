<?php

use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Receivables\Actions\PostReceivableAdjustment;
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
    $config = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $role = $argv[2];
    $parameters = $config['parameters'];
    if (! in_array($role, ['a', 'b'], true) || ! in_array($parameters['operation'], ['OPENING', 'ADJUSTMENT', 'NATIVE'], true)) {
        throw new RuntimeException('Invalid financial race role or operation.');
    }
    putenv('CRM_SCHEMA_PROFILE=full');
    $_ENV['CRM_SCHEMA_PROFILE'] = $_SERVER['CRM_SCHEMA_PROFILE'] = 'full';
    $app = require dirname(__DIR__, 4).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    if (config('crm.schema_profile') !== 'full') {
        throw new RuntimeException('Financial worker needs an uncached full profile.');
    }
    config(['database.default' => 'mysql', 'database.connections.mysql' => $config['connection'],
        'database.connections.mysql_report' => $config['report_connection'], 'payments.enabled' => $config['payments_enabled'],
        'crm.test_databases' => $config['test_databases'], 'crm.test_hosts' => $config['test_hosts']]);
    DB::purge('mysql');
    DB::purge('mysql_report');
    app(TestDatabaseGuard::class)->assertSafe();
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($config['clock_now'])));
    $worker = new WorkerContext(dirname($argv[1]), $role, 'receivable-opening', $parameters);
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $worker->record('worker_started', ['process_id' => getmypid(), 'connection_id' => $connectionId]);
    $watch = true;
    $contention = null;
    DB::listen(function (QueryExecuted $query) use ($worker, $role, &$watch, &$contention): void {
        $sql = strtolower($query->sql);
        if ($role !== 'a' || ! $watch || ! str_contains($sql, '`sites`') || ! str_contains($sql, 'for update')) {
            return;
        }
        $watch = false;
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('Opening worker must hold the site within its actual command transaction.');
        }
        $worker->signal('site_locked');
        $competitor = (int) $worker->waitFor('competitor_connection', 30);
        $deadline = microtime(true) + 20;
        do {
            foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                $pending = strtolower($process->Info ?? '');
                if ((int) $process->Id === $competitor && (str_contains($pending, '`request_results`') || (str_contains($pending, '`sites`') && str_contains($pending, 'for update')))) {
                    $contention = ['connection_id' => $competitor, 'wait_kind' => str_contains($pending, '`request_results`') ? 'request-claim-or-site-foreign-key' : 'site-lock'];

                    return;
                }
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('No real MySQL contention observed for financial opening.');
    });
    if ($role === 'b') {
        $worker->waitFor('site_locked', 30);
        $worker->signal('competitor_connection', $connectionId);
    }
    $actor = User::query()->findOrFail($parameters['actor_id']);
    $input = $parameters['inputs'][$role];
    $key = $parameters['keys'][$role];
    try {
        $result = match ($parameters['operation']) {
            'OPENING' => app(PostOpeningReceivable::class)->handle($actor, $key, $input),
            'ADJUSTMENT' => app(PostReceivableAdjustment::class)->handle($actor, $key, $input),
            'NATIVE' => app(SaveCatalogEntry::class)->handle($actor, CatalogKind::Customers, $input, $key, siteId: $parameters['site_id']),
        };
        $outcome = ['status' => 'success', 'result' => $result];
    } catch (DomainError $error) {
        $outcome = ['status' => 'domain_error', 'error_code' => $error->errorCode];
    }
    file_put_contents(dirname($argv[1]).'/'.$role.'.result.json', json_encode([...$outcome, 'connection_id' => $connectionId,
        'process_id' => getmypid(), 'contention' => $contention], JSON_THROW_ON_ERROR));
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, $error::class.': '.$error->getMessage().PHP_EOL.$error->getTraceAsString());
    exit(1);
}
