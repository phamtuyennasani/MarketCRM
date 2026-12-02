<?php

use App\Models\User;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Shifts\Actions\SkipPeriodSite;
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
    if (! in_array($role, ['a', 'b'], true) || ! in_array($profile, ['core', 'full'], true)) {
        throw new RuntimeException('Invalid shifts worker role/profile.');
    }
    putenv('CRM_SCHEMA_PROFILE='.$profile);
    $_ENV['CRM_SCHEMA_PROFILE'] = $profile;
    $_SERVER['CRM_SCHEMA_PROFILE'] = $profile;
    $app = require dirname(__DIR__, 4).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    if (config('crm.schema_profile') !== $profile) {
        throw new RuntimeException('Shifts worker schema profile differs; clear configuration cache.');
    }
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'], 'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    app(TestDatabaseGuard::class)->assertSafe();
    $parameters = $configuration['parameters'];
    $worker = new WorkerContext(dirname($argv[1]), $role, 'shifts', $parameters);
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $observed = false;
    if ($role === 'a') {
        $watch = true;
        DB::listen(function (QueryExecuted $query) use ($worker, &$watch, &$observed): void {
            if (! $watch || ! str_contains($query->sql, 'calendar_locks') || ! str_contains(strtolower($query->sql), 'for update')) {
                return;
            }
            $watch = false;
            $worker->signal('calendar_locked');
            $competitor = (int) $worker->waitFor('competitor_connection');
            $deadline = microtime(true) + 10;
            do {
                foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                    if ((int) $process->Id === $competitor && str_contains($process->Info ?? '', 'calendar_locks') && str_contains(strtolower($process->Info ?? ''), 'for update')) {
                        $observed = true;
                        break 2;
                    }
                }
                usleep(10000);
            } while (microtime(true) < $deadline);
            if (! $observed) {
                throw new RuntimeException('Competitor did not contend on the shared MySQL calendar lock.');
            }
        });
    } else {
        $worker->waitFor('calendar_locked');
        $worker->signal('competitor_connection', $connectionId);
    }
    $actor = User::query()->findOrFail($parameters['actor_id']);
    $key = 'race-'.$configuration['scenario'].'-'.$role;
    $data = ['business_period_id' => $role === 'b' && isset($parameters['second_period_id']) ? $parameters['second_period_id'] : ($parameters['period_id'] ?? null)];
    try {
        $result = match ($configuration['scenario']) {
            'create' => app(CreateBusinessPeriod::class)->handle($actor, $key, ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']),
            'activate', 'activate_backwards' => app(ActivateBusinessPeriod::class)->handle($actor, $key, [...$data, 'version' => 1]),
            'open' => app(OpenShift::class)->handle($actor, $key, [...$data, 'site_id' => $parameters['site_id']]),
            'open_skip' => $role === 'a'
                ? app(OpenShift::class)->handle($actor, $key, [...$data, 'site_id' => $parameters['site_id']])
                : app(SkipPeriodSite::class)->handle($actor, $key, [...$data, 'site_id' => $parameters['site_id'], 'version' => 2, 'reason' => 'Nghỉ cạnh tranh']),
            default => throw new RuntimeException('Unknown shifts race.'),
        };
        $outcome = ['result' => $result];
    } catch (DomainError $exception) {
        $outcome = ['error_code' => $exception->errorCode, 'status' => $exception->httpStatus];
    }
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode([...$outcome, 'contention_observed' => $observed, 'schema_profile' => $profile, 'transaction_level' => DB::transactionLevel()], JSON_THROW_ON_ERROR));
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
}
