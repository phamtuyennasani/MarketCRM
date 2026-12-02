<?php

use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Actions\SendPushDelivery;
use App\Modules\Notifications\Gateways\FakePushGateway;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\Concurrency\WorkerContext;
use Tests\Support\Notifications\FixtureResolver;
use Tests\Support\Notifications\FrozenClock;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$configuration = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$role = $argv[2];
try {
    putenv('APP_ENV=testing');
    putenv('CRM_SCHEMA_PROFILE='.$configuration['profile']);
    $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
    $_ENV['CRM_SCHEMA_PROFILE'] = $_SERVER['CRM_SCHEMA_PROFILE'] = $configuration['profile'];
    $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    config(['database.connections.mysql' => $configuration['connection'], 'database.default' => 'mysql',
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    app(TestDatabaseGuard::class)->assertSafe();
    $clock = new FrozenClock(new DateTimeImmutable('2026-12-02T00:00:00.123456Z'));
    $app->instance(Clock::class, $clock);
    $registry = new SourceRegistry;
    $registry->register('fixture.notification', new FixtureResolver);
    $app->instance(SourceRegistry::class, $registry);
    $gateway = new FakePushGateway;
    $app->instance(PushGateway::class, $gateway);
    $context = new WorkerContext(dirname($argv[1]), $role, 'notifications', $configuration['parameters']);
    $context->record('worker_booted', ['profile' => config('crm.schema_profile'), 'connection_id' => DB::selectOne('SELECT CONNECTION_ID() AS id')->id]);
    $gateway->beforeSend = function () use ($context): void {
        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException('Provider I/O held a database transaction.');
        }
        $context->record('provider_called');
    };
    $scenario = $configuration['scenario'];
    $table = $scenario === 'send_race' ? 'notification_deliveries' : 'notification_events';
    $status = $scenario === 'send_race' ? 'SENDING' : 'PROCESSING';
    $claimWritten = false;
    if ($role === 'a') {
        DB::listen(function (QueryExecuted $query) use ($context, $table, $status, $scenario, &$claimWritten): void {
            if ($claimWritten || ! str_starts_with(strtolower($query->sql), 'update `'.$table.'`') || ! in_array($status, $query->bindings, true)) {
                return;
            }
            $claimWritten = true;
            if ($scenario === 'lease_crash') {
                return;
            }
            $context->signal('claim_locked');
            $competitor = $context->waitFor('competitor_connection');
            $deadline = microtime(true) + 10;
            do {
                foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                    if ((int) $process->Id === (int) $competitor && str_contains($process->Info ?? '', '`'.$table.'`') && str_contains(strtolower($process->Info ?? ''), 'for update')) {
                        $context->record('database_contention_observed');

                        return;
                    }
                }
                usleep(10000);
            } while (microtime(true) < $deadline);
            throw new RuntimeException('Competitor never reached the notification row lock.');
        });
        if ($scenario === 'lease_crash') {
            Event::listen(TransactionCommitted::class, function () use (&$claimWritten, $context): void {
                if ($claimWritten) {
                    $context->record('crashed_after_committed_lease');
                    $context->signal('lease_committed');
                    exit(75);
                }
            });
        }
    } else {
        if ($scenario === 'lease_crash') {
            $context->waitFor('lease_committed');
            $clock->advance('+3 minutes');
        } else {
            $context->waitFor('claim_locked');
            $context->signal('competitor_connection', DB::selectOne('SELECT CONNECTION_ID() AS id')->id);
        }
    }
    $result = $scenario === 'send_race'
        ? app(SendPushDelivery::class)->send($configuration['parameters']['delivery_id'])
        : app(DispatchNotificationEvent::class)->dispatch($configuration['parameters']['event_id']);
    file_put_contents(dirname($argv[1]).'/'.$role.'.result.json', json_encode(['processed' => $result, 'transaction_level' => DB::transactionLevel()], JSON_THROW_ON_ERROR));
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage().PHP_EOL.$exception->getTraceAsString());
    exit(1);
}
