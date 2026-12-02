<?php

use App\Models\User;
use App\Models\WasteDocument;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\Concurrency\WorkerContext;

require dirname(__DIR__, 3).'/vendor/autoload.php';

try {
    $configuration = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $role = $argv[2];
    $profile = $configuration['schema_profile'];
    if (! in_array($role, ['a', 'b'], true) || ! in_array($profile, ['core', 'full'], true)) {
        throw new RuntimeException('Invalid image claim worker configuration.');
    }
    putenv('CRM_SCHEMA_PROFILE='.$profile);
    $_ENV['CRM_SCHEMA_PROFILE'] = $profile;
    $_SERVER['CRM_SCHEMA_PROFILE'] = $profile;
    $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    if (config('crm.schema_profile') !== $profile) {
        throw new RuntimeException('Image worker booted a different schema profile.');
    }
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'],
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    app(TestDatabaseGuard::class)->assertSafe();
    $worker = new WorkerContext(dirname($argv[1]), $role, $configuration['run_id'], $configuration['parameters']);
    $worker->record('worker_booted', ['schema_profile' => $profile, 'connection_id' => (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id]);
    $actor = User::query()->findOrFail($worker->parameters['actor_id']);
    $document = WasteDocument::query()->findOrFail($worker->parameters['document_'.$role]);
    if ($role === 'b') {
        $worker->waitFor('first_claimed');
        $worker->signal('competitor_connection', (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id);
    }
    try {
        DB::transaction(function () use ($worker, $actor, $document, $role): void {
            $document->update(['attachment_ids' => [$worker->parameters['attachment_id']]]);
            app(InventoryAttachments::class)->claim($actor, $document->site_id, InventoryAttachments::WASTE_IMAGE,
                [$worker->parameters['attachment_id']], 'WASTE_DOCUMENT', $document->id);
            if ($role === 'a') {
                $worker->signal('first_claimed');
                $competitor = (int) $worker->waitFor('competitor_connection');
                $deadline = microtime(true) + 10;
                $observed = false;
                do {
                    foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                        if ((int) $process->Id === $competitor && preg_match('/from\s+`?attachments`?.*for\s+update/is', $process->Info ?? '') === 1) {
                            $observed = true;
                            break 2;
                        }
                    }
                    usleep(10000);
                } while (microtime(true) < $deadline);
                if (! $observed) {
                    throw new RuntimeException('Second image claimant never reached the locked attachment query.');
                }
                $worker->record('database_contention_observed', ['connection_id' => $competitor]);
            }
        });
        $result = ['claimed' => true];
    } catch (ValidationException $exception) {
        if ($role !== 'b') {
            throw $exception;
        }
        $result = ['claimed' => false, 'errors' => array_keys($exception->errors())];
    }
    file_put_contents($worker->directory.'/'.$role.'.result.json', json_encode($result, JSON_THROW_ON_ERROR));
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
}
