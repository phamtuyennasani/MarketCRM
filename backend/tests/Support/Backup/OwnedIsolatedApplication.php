<?php

declare(strict_types=1);

namespace Tests\Support\Backup;

use App\Support\Backup\BackupConfig;
use App\Support\Backup\BackupFailure;
use App\Support\Backup\BackupPaths;
use App\Support\Backup\RestoreGuard;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class OwnedIsolatedApplication
{
    public static function boot(BackupConfig $config, string $side): Application
    {
        $env = self::environment($config, $side);
        foreach ($env as $key => $value) {
            putenv($key.'='.$value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
        $app = require $config->repository.'/backend/bootstrap/app.php';
        $file = $config->values[$side]['env_file'];
        $app->useEnvironmentPath(dirname($file))->loadEnvironmentFrom(basename($file));
        $app->make(Kernel::class)->bootstrap();
        config(['filesystems.disks.local.root' => $config->values[$side]['private_storage_root'], 'filesystems.disks.local.serve' => false,
            'notifications.push_enabled' => false]);
        Storage::forgetDisk('local');
        app(TestDatabaseGuard::class)->assertSafe();
        (new RestoreGuard)->identity(DB::connection()->getPdo(), $config, $side);
        if (config('crm.schema_profile') !== $config->values['profile']) {
            throw new BackupFailure('BR01', 2, 'Owned restored application profile differs.');
        }

        return $app;
    }

    /** @return array<string,string> */
    public static function environment(BackupConfig $config, string $side): array
    {
        if (! in_array($config->values['profile'], ['core', 'full'], true) || ! in_array($side, ['source', 'target'], true)) {
            throw new BackupFailure('BR01', 2, 'Bootstrap requires an explicit owned schema profile.');
        }
        $env = $config->environment($side);
        foreach (['APP_ENV' => 'testing', 'PUSH_GATEWAY' => 'disabled', 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'log',
            'QUEUE_CONNECTION' => 'database', 'FILESYSTEM_DISK' => 'local'] as $key => $value) {
            if (($env[$key] ?? null) !== $value) {
                throw new BackupFailure('BR01', 2, 'Owned application environment is not isolated.');
            }
        }
        $private = dirname($config->values[$side]['env_file']);
        foreach (['APP_CONFIG_CACHE', 'APP_SERVICES_CACHE', 'APP_PACKAGES_CACHE', 'APP_EVENTS_CACHE', 'APP_ROUTES_CACHE', 'LARAVEL_STORAGE_PATH'] as $key) {
            $path = $env[$key] ?? '';
            $parent = $path === '' ? '' : (is_dir($path) ? $path : dirname($path));
            if ($parent === '' || ! BackupPaths::within(BackupPaths::canonical($parent), $private)
                || BackupPaths::within(BackupPaths::canonical($parent), $config->repository.'/backend')) {
                throw new BackupFailure('BR01', 2, 'Owned application cache/storage escapes its private environment.');
            }
        }

        return [...$env, 'CRM_SCHEMA_PROFILE' => $config->values['profile'], 'CRM_TEST_DATABASES' => $config->values[$side]['database']['name'],
            'CRM_TEST_HOSTS' => $config->values[$side]['database']['host'], 'DB_URL' => '', 'DB_SOCKET' => ''];
    }
}
