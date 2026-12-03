<?php

use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\Transfer;
use App\Models\TransferReceipt;
use App\Models\TransferResolution;
use App\Models\TransferReturnClosure;
use App\Models\TransferReturnReceipt;
use App\Models\User;
use App\Modules\Transfers\Actions\CloseTransferReturnRemainder;
use App\Modules\Transfers\Actions\CreateTransferReturn;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
use App\Modules\Transfers\Actions\RecordTransitWaste;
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
    $operations = [
        'create_then_normal' => ['CREATE_RETURN', 'NORMAL_RECEIPT'],
        'normal_then_create' => ['NORMAL_RECEIPT', 'CREATE_RETURN'],
        'create_then_waste' => ['CREATE_RETURN', 'WASTE'],
        'waste_then_create' => ['WASTE', 'CREATE_RETURN'],
        'two_creates' => ['CREATE_RETURN', 'CREATE_RETURN'],
        'two_return_receipts' => ['RETURN_RECEIPT', 'RETURN_RECEIPT'],
        'return_then_close' => ['RETURN_RECEIPT', 'CLOSE_RETURN'],
        'close_then_return' => ['CLOSE_RETURN', 'RETURN_RECEIPT'],
    ];
    if (! in_array($profile, ['core', 'full'], true) || ! isset($operations[$scenario]) || ! in_array($role, ['a', 'b'], true)) {
        throw new RuntimeException('Invalid transfer worker profile/scenario/role.');
    }
    putenv('CRM_SCHEMA_PROFILE='.$profile);
    $_ENV['CRM_SCHEMA_PROFILE'] = $profile;
    $_SERVER['CRM_SCHEMA_PROFILE'] = $profile;
    $app = require dirname(__DIR__, 4).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    if (config('crm.schema_profile') !== $profile) {
        throw new RuntimeException('Transfer worker schema profile differs; clear configuration cache.');
    }
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'],
        'database.connections.mysql_report' => $configuration['report_connection'],
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    DB::purge('mysql_report');
    app(TestDatabaseGuard::class)->assertSafe();
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($configuration['clock_now'])));
    $parameters = $configuration['parameters'];
    $worker = new WorkerContext(dirname($argv[1]), $role, 'transfer-returns', $parameters);
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $worker->record('worker_started', ['process_id' => getmypid(), 'connection_id' => $connectionId, 'monotonic_ns' => hrtime(true)]);
    $initial = null;
    $siteRead = null;
    $contention = null;
    $watch = true;
    $claims = 0;
    $snapshot = fn (): array => [
        'shift_status' => Shift::query()->findOrFail($parameters['watched_shift_id'])->status,
        'transfer_status' => Transfer::query()->findOrFail($parameters['transfer_id'])->status,
        'transfer_version' => Transfer::query()->findOrFail($parameters['transfer_id'])->version,
        'source_qty' => StockBalance::query()->where('location_id', $parameters['source_location_id'])->sum('qty'),
        'destination_qty' => StockBalance::query()->where('location_id', $parameters['destination_location_id'])->sum('qty'),
        'receipts' => TransferReceipt::query()->count(),
        'return_receipts' => TransferReturnReceipt::query()->count(),
        'resolutions' => TransferResolution::query()->count(),
        'closures' => TransferReturnClosure::query()->count(),
    ];
    DB::listen(function (QueryExecuted $query) use ($worker, $role, &$watch, &$initial, &$siteRead, &$contention, &$claims, $snapshot): void {
        $sql = strtolower($query->sql);
        if (str_starts_with($sql, 'insert into `request_results`')) {
            $claims++;

            return;
        }
        if (! str_contains($sql, '`sites`') || ! str_contains($sql, 'for update')) {
            return;
        }
        if ($siteRead === null) {
            $siteRead = ['sql' => $sql, 'bindings' => $query->bindings, ...$snapshot()];
        }
        if ($role !== 'a' || ! $watch) {
            return;
        }
        $watch = false;
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('A must hold Site in the actual transfer/sale transaction.');
        }
        $initial = ['sql' => $sql, 'bindings' => $query->bindings, ...$snapshot()];
        $worker->record('site_lock_acquired', ['monotonic_ns' => hrtime(true), 'bindings' => $query->bindings]);
        $worker->signal('site_locked');
        $competitor = (int) $worker->waitFor('competitor_connection');
        $deadline = microtime(true) + 10;
        do {
            foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                $pending = strtolower($process->Info ?? '');
                $isClaim = preg_match('/^insert\\s+into\\s+`?request_results`?\\s/i', $pending) === 1;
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
        $worker->signal('competitor_connection', $connectionId);
    }
    $actor = User::query()->findOrFail($parameters['actor_id']);
    $key = 'race-return-'.$scenario.'-'.$role;
    $operation = $operations[$scenario][$role === 'a' ? 0 : 1];
    try {
        $result = match ($operation) {
            'CREATE_RETURN' => app(CreateTransferReturn::class)->handle($actor, $parameters['transfer_id'], $key,
                [...$parameters['create_input'], 'code' => $parameters['create_input']['code'].'-'.$role]),
            'NORMAL_RECEIPT' => app(ReceiveTransfer::class)->handle($actor, $parameters['transfer_id'], $key, $parameters['normal_input']),
            'WASTE' => app(RecordTransitWaste::class)->handle($actor, $parameters['transfer_id'], $key, $parameters['waste_input']),
            'RETURN_RECEIPT' => app(ReceiveTransferReturn::class)->handle($actor, $parameters['transfer_id'], $parameters['resolution_id'], $key,
                [...$parameters['return_input'], 'receipt_ref' => $parameters['return_input']['receipt_ref'].'-'.$role]),
            'CLOSE_RETURN' => app(CloseTransferReturnRemainder::class)->handle($actor, $parameters['transfer_id'], $parameters['resolution_id'], $key, $parameters['close_input']),
        };
        $outcome = ['result' => $result];
    } catch (DomainError $error) {
        $outcome = ['error_code' => $error->errorCode, 'status' => $error->httpStatus, 'details' => $error->details];
    }
    $worker->record('command_finished', ['result' => isset($outcome['result']) ? 'committed' : 'rolled_back', 'monotonic_ns' => hrtime(true)]);
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode([...$outcome, 'operation' => $operation,
        'connection_id' => $connectionId, 'process_id' => getmypid(), 'initial' => $initial, 'site_read' => $siteRead, 'contention' => $contention,
        'request_claim_attempts' => $claims, 'schema_profile' => $profile, 'clock_now' => app(Clock::class)->now()->format('Y-m-d\\TH:i:s.uP'),
        'transaction_level' => DB::transactionLevel(), 'isolation' => DB::selectOne('SELECT @@transaction_isolation AS value')->value], JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    fwrite(STDERR, $error::class.': '.$error->getMessage().PHP_EOL);
    exit(1);
}
