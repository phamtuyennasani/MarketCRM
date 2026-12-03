<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Reporting\Financial\Services\CashReportData;
use App\Modules\Reporting\Financial\Services\HandoverReportData;
use App\Modules\Reporting\Financial\Services\ReceiptReportData;
use App\Modules\Reporting\Financial\Services\RefundReportData;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Support\Concurrency\WorkerContext;
use Tests\Unit\Shared\FrozenClock;

require dirname(__DIR__, 4).'/vendor/autoload.php';

try {
    $configuration = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $role = $argv[2];
    if (! in_array($role, ['a', 'b'], true)) {
        throw new RuntimeException('Invalid report worker role.');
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
    $parameters = $configuration['parameters'];
    $worker = new WorkerContext(dirname($argv[1]), $role, $configuration['scenario'], $parameters);
    $readerObserved = false;
    $reportConnections = [];
    $filters = ['site_ids' => [$parameters['site_id']], 'as_of' => '2099-12-31T23:59:59Z', 'mode' => 'EFFECTIVE'];
    if ($role === 'a') {
        $watch = true;
        DB::listen(static function (QueryExecuted $query) use ($worker, &$watch, &$readerObserved, &$reportConnections): void {
            if ($query->connectionName !== 'mysql_report') {
                return;
            }
            if ($query->connection->transactionLevel() !== 1) {
                throw new RuntimeException('Financial adapters opened a nested report transaction.');
            }
            if ($watch && str_contains($query->sql, '`payment_receipts`')) {
                $watch = false;
                $reportConnections[] = (int) $query->connection->selectOne('SELECT CONNECTION_ID() AS id')->id;
                // This real SELECT already established the reader snapshot. The writer commits before the next adapter reads.
                $worker->signal('snapshot_established');
                $worker->waitFor('payout_committed', 30);
                $readerObserved = true;
            }
        });
        $capture = static fn (): array => app(ReadSnapshot::class)->run(static function (Connection $db) use ($filters): array {
            $receipt = app(ReceiptReportData::class)->capture($db, $filters, null);
            $refund = app(RefundReportData::class)->capture($db, $filters, null);
            $cash = app(CashReportData::class)->capture($db, $filters, null);
            $handover = app(HandoverReportData::class)->capture($db, $filters, null);

            return ['receipt' => $receipt['summary'], 'refund' => $refund['summary'], 'cash' => $cash['rows'],
                'handover' => $handover['summary'], 'isolation' => $db->selectOne('SELECT @@transaction_isolation AS value')->value,
                'report_connection_id' => (int) $db->selectOne('SELECT CONNECTION_ID() AS id')->id];
        });
        $before = $capture();
        $after = $capture();
        $result = ['before' => $before, 'after' => $after];
    } else {
        $worker->waitFor('snapshot_established', 30);
        $actor = User::query()->findOrFail($parameters['actor_id']);
        $posted = app(PostRefundPayout::class)->handle($actor, 'report-snapshot-actual-payout', $parameters['confirmation']);
        $worker->signal('payout_committed');
        $result = ['status' => $posted['status'], 'document_id' => $posted['document_id']];
    }
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode(['result' => $result, 'pid' => getmypid(),
        'connection_id' => (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id, 'snapshot_observed' => $readerObserved,
        'report_connections' => $reportConnections, 'transaction_level' => DB::transactionLevel(),
        'report_transaction_level' => DB::connection('mysql_report')->transactionLevel(),
        'foreign_key_checks' => (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS value')->value], JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    fwrite(STDERR, 'Report worker failed: '.$error::class.' at '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
    exit(1);
}
