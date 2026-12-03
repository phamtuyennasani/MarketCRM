<?php

declare(strict_types=1);

use App\Support\Backup\BackupPaths;
use Illuminate\Support\Facades\DB;
use Tests\Support\Backup\IsolatedApplication;
use Tests\Support\TestSandboxLease;

require dirname(__DIR__, 3).'/vendor/autoload.php';

try {
    if (count($argv) !== 3 || $argv[1] !== '--context') {
        throw new LogicException('Explicit private sandbox lease context required.');
    }
    $file = BackupPaths::canonical($argv[2], false);
    BackupPaths::assertPrivate($file);
    $context = json_decode(BackupPaths::read($file), true, flags: JSON_THROW_ON_ERROR);
    $root = BackupPaths::canonical(dirname($file));
    if (! in_array($context['operation'] ?? null, ['hold', 'try'], true) || ! in_array($context['profile'] ?? null, ['core', 'full'], true)
        || ! in_array($context['host'] ?? null, ['127.0.0.1', 'localhost'], true)) {
        throw new LogicException('Invalid explicit integration-worker mode.');
    }
    IsolatedApplication::boot($context['env_file'], $context['private_root'], $context['side']);
    config(['crm.schema_profile' => $context['profile'], 'crm.test_hosts' => ['127.0.0.1', 'localhost']]);
    $connection = config('database.connections.mysql');
    $connection['host'] = $context['host'];
    config(['database.connections.lease_alias' => $connection]);
    $metadata = TestSandboxLease::acquire(DB::connection('lease_alias'));
    // A purge/reconnect of Laravel must not release the dedicated owner PDO.
    DB::purge('lease_alias');
    if ($metadata !== TestSandboxLease::acquire(DB::connection('lease_alias'))) {
        throw new LogicException('Dedicated lease identity changed after framework purge.');
    }
    if ($context['operation'] === 'hold') {
        $temporary = BackupPaths::child($root, 'owner-ready.tmp');
        BackupPaths::writeJson($temporary, $metadata);
        if (! rename($temporary, BackupPaths::child($root, 'owner-ready.json'))) {
            throw new LogicException('Cannot publish the complete lease-owner ready signal.');
        }
        $until = hrtime(true) + 30000000000;
        while (! is_file(BackupPaths::child($root, 'release-owner'))) {
            if (hrtime(true) >= $until) {
                throw new LogicException('Integration owner timed out waiting for release.');
            }
            usleep(10000);
        }
    }
    echo json_encode(['status' => 'CLAIMED', 'key' => $metadata['key'], 'database' => $metadata['database'], 'pid' => $metadata['pid']], JSON_THROW_ON_ERROR)."\n";
    exit(0);
} catch (Throwable $error) {
    $blocked = $error instanceof LogicException && $error->getMessage() === 'Another process owns this MySQL test sandbox; no reset or cleanup is allowed.';
    echo json_encode(['status' => $blocked ? 'BLOCKED' : 'FAILED'], JSON_THROW_ON_ERROR)."\n";
    exit($blocked ? 20 : 2);
}
