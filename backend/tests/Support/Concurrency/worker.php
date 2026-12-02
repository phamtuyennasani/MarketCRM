<?php

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\Concurrency\CommandScenarios;
use Tests\Support\Concurrency\WorkerContext;

require dirname(__DIR__, 3).'/vendor/autoload.php';

try {
    $configuration = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $role = $argv[2];
    if (! in_array($role, ['a', 'b'], true)) {
        throw new RuntimeException('Unknown concurrency worker role.');
    }
    $profile = $configuration['schema_profile'];
    if (! in_array($profile, ['core', 'full'], true)) {
        throw new RuntimeException('Unknown concurrency worker schema profile.');
    }

    // Providers choose migration/module paths while the application boots.
    putenv('CRM_SCHEMA_PROFILE='.$profile);
    $_ENV['CRM_SCHEMA_PROFILE'] = $profile;
    $_SERVER['CRM_SCHEMA_PROFILE'] = $profile;

    $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    if (config('crm.schema_profile') !== $profile) {
        throw new RuntimeException('Worker booted a different schema profile; clear cached configuration.');
    }
    config([
        'database.default' => 'mysql',
        'database.connections.mysql' => $configuration['connection'],
        'crm.test_databases' => $configuration['test_databases'],
        'crm.test_hosts' => $configuration['test_hosts'],
    ]);
    DB::purge('mysql');
    app(TestDatabaseGuard::class)->assertSafe();

    $context = new WorkerContext(dirname($argv[1]), $role, $configuration['run_id'], $configuration['parameters']);
    $context->record('worker_booted', ['schema_profile' => config('crm.schema_profile')]);
    $result = CommandScenarios::run($configuration['scenario'], $context);
    file_put_contents($context->directory.'/'.$role.'.result.json', json_encode($result, JSON_THROW_ON_ERROR));
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
}
