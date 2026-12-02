<?php

use App\Models\OpeningBalance;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Support\Concurrency\WorkerContext;

require dirname(__DIR__, 4).'/vendor/autoload.php';

try {
    $configuration = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $role = $argv[2];
    $profile = $configuration['schema_profile'];
    $scenario = $configuration['scenario'];
    if (! in_array($role, ['a', 'b'], true) || ! in_array($profile, ['core', 'full'], true)
        || ! in_array($scenario, ['two_drafts', 'post_then_open', 'open_then_post', 'same_key'], true)) {
        throw new RuntimeException('Invalid inventory worker role/profile/scenario.');
    }
    putenv('CRM_SCHEMA_PROFILE='.$profile);
    $_ENV['CRM_SCHEMA_PROFILE'] = $profile;
    $_SERVER['CRM_SCHEMA_PROFILE'] = $profile;
    $app = require dirname(__DIR__, 4).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    if (config('crm.schema_profile') !== $profile) {
        throw new RuntimeException('Inventory worker schema profile differs; clear configuration cache.');
    }
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'],
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    app(TestDatabaseGuard::class)->assertSafe();
    $parameters = $configuration['parameters'];
    $worker = new WorkerContext(dirname($argv[1]), $role, 'inventory', $parameters);
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $contention = null;
    $calendarLocked = false;
    $initial = null;
    $siteRead = null;
    $watch = true;
    DB::listen(function (QueryExecuted $query) use ($worker, $role, $scenario, $parameters, &$watch, &$contention, &$calendarLocked, &$initial, &$siteRead): void {
        $sql = strtolower($query->sql);
        if (str_contains($sql, 'calendar_locks') && str_contains($sql, 'for update')) {
            $calendarLocked = true;
        }
        if ($role === 'b' && $siteRead === null && str_contains($sql, '`sites`') && str_contains($sql, 'for update')) {
            $siteRead = ['sql' => $sql, 'calendar_locked' => $calendarLocked,
                'opening_status' => Site::query()->findOrFail($parameters['site_id'])->opening_status,
                'document_status' => OpeningBalance::query()->findOrFail($parameters['first_draft_id'])->status,
                'events' => StockEvent::count(), 'balances' => StockBalance::count()];
        }
        if ($role !== 'a' || ! $watch || ! str_contains($sql, '`sites`') || ! str_contains($sql, 'for update')) {
            return;
        }
        $watch = false;
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('The first worker must hold the site inside the production transaction.');
        }
        $initial = ['sql' => $sql, 'opening_status' => Site::query()->findOrFail($parameters['site_id'])->opening_status,
            'document_status' => OpeningBalance::query()->findOrFail($parameters['first_draft_id'])->status,
            'events' => StockEvent::count(), 'balances' => StockBalance::count()];
        $worker->signal('site_locked');
        $competitor = (int) $worker->waitFor('competitor_connection');
        $deadline = microtime(true) + 10;
        do {
            foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                $pending = strtolower($process->Info ?? '');
                // A different key still waits here: request_results.site_id must
                // acquire a shared FK lock on the Site row held exclusively by A.
                $matches = preg_match('/^insert\s+into\s+`?request_results`?\s/i', $pending) === 1;
                if ((int) $process->Id === $competitor && $matches) {
                    $contention = ['connection_id' => $competitor, 'sql' => $pending, 'state' => $process->State,
                        'wait_kind' => $scenario === 'same_key' ? 'request-key' : 'site-foreign-key'];
                    $worker->record('mysql_contention_observed', $contention);

                    return;
                }
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('The competitor did not wait on the held '.($scenario === 'same_key' ? 'request key' : 'site foreign key').' in MySQL.');
    });
    if ($role === 'b') {
        $worker->waitFor('site_locked');
        $worker->signal('competitor_connection', $connectionId);
    }
    $actor = User::query()->findOrFail($parameters['actor_id']);
    $key = 'race-inventory-'.$scenario.($scenario === 'same_key' ? '' : '-'.$role);
    $open = ($scenario === 'post_then_open' && $role === 'b') || ($scenario === 'open_then_post' && $role === 'a');
    $draftId = $role === 'b' && $scenario === 'two_drafts' ? $parameters['second_draft_id'] : $parameters['first_draft_id'];
    try {
        $result = $open
            ? app(OpenShift::class)->handle($actor, $key, ['site_id' => $parameters['site_id'], 'business_period_id' => $parameters['period_id']])
            : app(PostOpeningBalance::class)->handle($actor, $key, ['opening_balance_id' => $draftId, 'version' => 1]);
        $outcome = ['result' => $result];
    } catch (DomainError $exception) {
        $outcome = ['error_code' => $exception->errorCode, 'status' => $exception->httpStatus];
    }
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode([...$outcome, 'contention' => $contention, 'initial' => $initial, 'site_read' => $siteRead,
        'calendar_locked' => $calendarLocked, 'connection_id' => $connectionId, 'schema_profile' => $profile, 'transaction_level' => DB::transactionLevel(),
        'final_opening_status' => Site::query()->findOrFail($parameters['site_id'])->opening_status,
        'final_events' => StockEvent::count(), 'final_balances' => StockBalance::count()], JSON_THROW_ON_ERROR));
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
}
