<?php

use App\Models\GoodsReceipt;
use App\Models\NotificationEvent;
use App\Models\PurchasePlan;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\User;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\PurchasePlanCommands;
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
    if (! in_array($role, ['a', 'b'], true) || ! in_array($profile, ['core', 'full'], true)
        || ! in_array($scenario, ['same_key', 'different_keys', 'receive_then_close', 'close_then_receive', 'counting_then_receive'], true)) {
        throw new RuntimeException('Invalid purchasing worker role/profile/scenario.');
    }
    putenv('CRM_SCHEMA_PROFILE='.$profile);
    $_ENV['CRM_SCHEMA_PROFILE'] = $profile;
    $_SERVER['CRM_SCHEMA_PROFILE'] = $profile;
    $app = require dirname(__DIR__, 4).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    if (config('crm.schema_profile') !== $profile) {
        throw new RuntimeException('Purchasing worker schema profile differs; clear configuration cache.');
    }
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'],
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    app(TestDatabaseGuard::class)->assertSafe();
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($configuration['clock_now'])));
    $parameters = $configuration['parameters'];
    $worker = new WorkerContext(dirname($argv[1]), $role, 'purchasing', $parameters);
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $initial = null;
    $siteRead = null;
    $contention = null;
    $watch = true;
    DB::listen(function (QueryExecuted $query) use ($worker, $role, $scenario, $parameters, &$watch, &$initial, &$siteRead, &$contention): void {
        $sql = strtolower($query->sql);
        if (! str_contains($sql, '`sites`') || ! str_contains($sql, 'for update')) {
            return;
        }
        if ($role === 'b' && $siteRead === null) {
            $plan = PurchasePlan::query()->findOrFail($parameters['plan_id']);
            $siteRead = ['sql' => $sql, 'plan_version' => $plan->version, 'plan_status' => $plan->status,
                'shift_status' => Shift::query()->findOrFail($parameters['shift_id'])->status, 'receipts' => GoodsReceipt::count()];
        }
        if ($role !== 'a' || ! $watch) {
            return;
        }
        $watch = false;
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('Worker A must hold Site in the actual outer transaction.');
        }
        $plan = PurchasePlan::query()->findOrFail($parameters['plan_id']);
        $initial = ['sql' => $sql, 'plan_version' => $plan->version, 'plan_status' => $plan->status,
            'shift_status' => Shift::query()->findOrFail($parameters['shift_id'])->status, 'receipts' => GoodsReceipt::count()];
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
                    $worker->record('mysql_contention_observed', $contention);

                    return;
                }
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('Competitor did not contend on the held request key or Site in MySQL.');
    });
    if ($role === 'b') {
        $worker->waitFor('site_locked');
        $worker->signal('competitor_connection', $connectionId);
    }
    $actor = User::query()->findOrFail($parameters['actor_id']);
    $key = 'race-purchasing-'.$scenario.($scenario === 'same_key' ? '' : '-'.$role);
    $close = ($scenario === 'receive_then_close' && $role === 'b') || ($scenario === 'close_then_receive' && $role === 'a');
    try {
        if ($scenario === 'counting_then_receive' && $role === 'a') {
            // Test-only competing shift transition, with the production lock
            // order. No fake producer, endpoint, stock movement or balance.
            $result = DB::transaction(function () use ($parameters): array {
                Site::query()->whereKey($parameters['site_id'])->lockForUpdate()->firstOrFail();
                $shift = Shift::query()->whereKey($parameters['shift_id'])->where('site_id', $parameters['site_id'])->lockForUpdate()->firstOrFail();
                if ($shift->status !== 'OPEN') {
                    throw new RuntimeException('Counting fixture requires an open shift.');
                }
                $shift->fill(['status' => 'COUNTING', 'version' => $shift->version + 1])->save();

                return ['document_id' => $shift->id, 'status' => $shift->status, 'test_fixture_transition' => true];
            });
        } elseif ($close) {
            $result = app(PurchasePlanCommands::class)->closeShort($actor, $parameters['plan_id'], $key,
                ['site_id' => $parameters['site_id'], 'version' => 1, 'reason' => 'Nhà cung cấp xác nhận không giao phần còn lại.']);
        } else {
            $result = app(ReceiveGoods::class)->handle($actor, $parameters['plan_id'], $key, $parameters['input']);
        }
        $outcome = ['result' => $result];
    } catch (DomainError $exception) {
        $outcome = ['error_code' => $exception->errorCode, 'status' => $exception->httpStatus, 'details' => $exception->details];
    }
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode([...$outcome, 'connection_id' => $connectionId, 'contention' => $contention,
        'initial' => $initial, 'site_read' => $siteRead, 'schema_profile' => $profile, 'transaction_level' => DB::transactionLevel(),
        'clock_now' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'), 'isolation' => DB::selectOne('SELECT @@transaction_isolation AS value')->value,
        'receipts' => GoodsReceipt::count(), 'balances' => StockBalance::count(), 'outbox_events' => NotificationEvent::count()], JSON_THROW_ON_ERROR));
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
}
