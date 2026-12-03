<?php

use App\Models\User;
use App\Modules\Reporting\Queries\ReportQuery;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Concurrency\WorkerContext;
use Tests\Unit\Shared\FrozenClock;

require dirname(__DIR__, 4).'/vendor/autoload.php';
try {
    $configuration = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $role = $argv[2];
    $parameters = $configuration['parameters'];
    if (! in_array($role, ['reader', 'writer'], true)
        || ! in_array($parameters['scenario'], ['dispatch', 'receive'], true)
        || ! in_array($configuration['schema_profile'], ['core', 'full'], true)) {
        throw new RuntimeException('Invalid report snapshot worker intent.');
    }
    putenv('CRM_SCHEMA_PROFILE='.$configuration['schema_profile']);
    $_ENV['CRM_SCHEMA_PROFILE'] = $configuration['schema_profile'];
    $_SERVER['CRM_SCHEMA_PROFILE'] = $configuration['schema_profile'];
    $app = require dirname(__DIR__, 4).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'],
        'database.connections.mysql_report' => $configuration['report_connection'],
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    DB::purge('mysql_report');
    app(TestDatabaseGuard::class)->assertSafe();
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($configuration['clock_now'])));
    Queue::fake();
    $worker = new WorkerContext(dirname($argv[1]), $role, 'report-snapshot', $parameters);
    $actor = User::query()->findOrFail($parameters['actor_id']);
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $captured = null;
    if ($role === 'reader') {
        $first = true;
        DB::listen(function (QueryExecuted $query) use ($worker, &$first, &$captured): void {
            $sql = strtolower($query->sql);
            // Pause after the old ledger aggregate was read, before the
            // transfer and source-document queries belonging to the same report.
            if (! $first || $query->connectionName !== 'mysql_report'
                || ! str_contains($sql, 'stock_movements') || ! str_contains($sql, 'group by')) {
                return;
            }
            $first = false;
            $db = DB::connection('mysql_report');
            $captured = ['transaction_level' => $db->transactionLevel(),
                'connection_id' => (int) $db->selectOne('SELECT CONNECTION_ID() AS id')->id, 'sql' => $sql];
            $worker->signal('reader_captured');
            $worker->waitFor('writer_committed', 60);
        });
        $report = app(ReportQuery::class)->read($actor, 'transfers', ['site_ids' => $parameters['site_ids'], 'include_costs' => false]);
        if ($captured === null) {
            throw new RuntimeException('Report did not reach the ledger snapshot barrier.');
        }
        $outcome = ['summary' => $report['summary'], 'rows' => $report['rows'], 'as_of' => $report['as_of'], 'captured' => $captured,
            'report_transaction_level_after' => DB::connection('mysql_report')->transactionLevel()];
    } else {
        $worker->waitFor('reader_captured', 60);
        $action = $parameters['scenario'] === 'dispatch' ? DispatchTransfer::class : ReceiveTransfer::class;
        $result = app($action)->handle($actor, $parameters['transfer_id'], 'snapshot-'.$parameters['scenario'], $parameters['input']);
        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException('Writer did not commit its transfer transaction.');
        }
        $worker->signal('writer_committed');
        $outcome = ['document_id' => $result['document_id']];
    }
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode([...$outcome, 'pid' => getmypid(),
        'connection_id' => $connectionId, 'schema_profile' => config('crm.schema_profile'),
        'write_isolation' => DB::selectOne('SELECT @@transaction_isolation AS value')->value,
        'transaction_level_after' => DB::transactionLevel()], JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    fwrite(STDERR, $error::class.': '.$error->getMessage().PHP_EOL);
    exit(1);
}
