<?php

use App\Models\NotificationEvent;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\Notifications\FrozenClock;

require dirname(__DIR__, 5).'/vendor/autoload.php';

try {
    // Connection credentials stay on stdin, never in argv or a temporary file.
    $configuration = json_decode(file_get_contents('php://stdin'), true, flags: JSON_THROW_ON_ERROR);
    putenv('APP_ENV=testing');
    putenv('CRM_SCHEMA_PROFILE='.$configuration['profile']);
    $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
    $_ENV['CRM_SCHEMA_PROFILE'] = $_SERVER['CRM_SCHEMA_PROFILE'] = $configuration['profile'];
    $app = require dirname(__DIR__, 5).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'],
        'database.connections.mysql_report' => $configuration['report_connection'],
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    DB::purge('mysql_report');
    app(TestDatabaseGuard::class)->assertSafe();
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($configuration['now'])));
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $claimed = false;
    DB::listen(function (QueryExecuted $query) use (&$claimed): void {
        if (str_starts_with(strtolower($query->sql), 'update `notification_events`') && in_array('PROCESSING', $query->bindings, true)) {
            $claimed = true;
        }
    });
    Event::listen(TransactionCommitted::class, function () use (&$claimed, $configuration, $connectionId): void {
        if ($claimed && DB::transactionLevel() === 0) {
            $event = NotificationEvent::query()->findOrFail($configuration['event_id']);
            echo json_encode(['status' => $event->status, 'transaction_level' => DB::transactionLevel(), 'connection_id' => $connectionId], JSON_THROW_ON_ERROR);
            exit(75);
        }
    });
    // Retain the real registered transfer resolver; never install FixtureResolver.
    app(DispatchNotificationEvent::class)->dispatch($configuration['event_id']);
    exit(2);
} catch (Throwable $error) {
    fwrite(STDERR, 'Real stock notification worker failed: '.$error::class.PHP_EOL);
    exit(1);
}
