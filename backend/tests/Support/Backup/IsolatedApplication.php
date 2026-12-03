<?php

declare(strict_types=1);

namespace Tests\Support\Backup;

use App\Support\Backup\BackupConfig;
use App\Support\Backup\BackupPaths;
use App\Support\Database\TestDatabaseGuard;
use Dotenv\Dotenv;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class IsolatedApplication
{
    /** Explicit config-bound native sandbox path; boot()/identity() retain the strict B12 defaults. */
    public static function bootOwned(BackupConfig $config, string $side): Application
    {
        if ($config->values['profile'] !== 'core') {
            throw new RuntimeException('Owned core bootstrap requires the explicit core profile.');
        }

        return OwnedIsolatedApplication::boot($config, $side);
    }

    public static function boot(string $envFile, string $privateRoot, string $side): Application
    {
        if (! in_array($side, ['source', 'target'], true) || ! is_file($envFile) || ! is_dir($privateRoot)) {
            throw new RuntimeException('B12 isolated application paths invalid.');
        }
        $env = Dotenv::parse(BackupPaths::read($envFile));
        ['database' => $name, 'user' => $user] = self::identity($env, $side);
        $privateDirectory = realpath(dirname($envFile));
        foreach (['APP_CONFIG_CACHE', 'APP_SERVICES_CACHE', 'APP_PACKAGES_CACHE', 'APP_EVENTS_CACHE', 'APP_ROUTES_CACHE', 'LARAVEL_STORAGE_PATH'] as $key) {
            $path = $env[$key] ?? null;
            $parent = is_string($path) ? realpath(dirname($path)) : false;
            if ($parent === false || $privateDirectory === false
                || ! (strtolower($parent) === strtolower($privateDirectory) || str_starts_with(strtolower($parent), strtolower($privateDirectory).DIRECTORY_SEPARATOR))) {
                throw new RuntimeException('B12 refuses shared application cache or storage paths.');
            }
        }
        foreach ([...$env, 'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'DB_SOCKET' => '', 'CRM_SCHEMA_PROFILE' => 'core', 'CRM_TEST_DATABASES' => $name,
            'CRM_TEST_HOSTS' => '127.0.0.1', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'database', 'MAIL_MAILER' => 'log'] as $key => $value) {
            if (! is_string($value)) {
                throw new RuntimeException('B12 environment value type invalid.');
            }
            putenv($key.'='.$value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
        if (is_file(dirname(__DIR__, 3).'/bootstrap/cache/config.php')) {
            throw new RuntimeException('B12 refuses shared cached application configuration.');
        }
        $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
        $app->useEnvironmentPath(dirname($envFile))->loadEnvironmentFrom(basename($envFile));
        $app->make(Kernel::class)->bootstrap();
        config(['filesystems.disks.local.root' => realpath($privateRoot), 'filesystems.disks.local.serve' => false, 'notifications.push_enabled' => false]);
        Storage::forgetDisk('local');
        app(TestDatabaseGuard::class)->assertSafe();
        $actual = DB::selectOne('SELECT DATABASE() db,CURRENT_USER() account,VERSION() version');
        if ($actual->db !== $name || $actual->account !== $user.'@127.0.0.1' || $actual->version !== '9.6.0') {
            throw new RuntimeException('B12 connected identity differs.');
        }

        return $app;
    }

    /** @param array<string,mixed> $env
     * @return array{database:string,user:string}
     */
    public static function identity(array $env, string $side): array
    {
        if (! in_array($side, ['source', 'target'], true)) {
            throw new RuntimeException('B12 isolated side invalid.');
        }
        $name = $side === 'source' ? 'marketcrm_b12_source_test' : 'marketcrm_b12_restore_test';
        $user = $side === 'source' ? 'marketcrm_b12_source' : 'marketcrm_b12_restore';
        $required = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_DATABASE' => $name,
            'DB_USERNAME' => $user, 'QUEUE_CONNECTION' => 'database', 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array',
            'FILESYSTEM_DISK' => 'local', 'MAIL_MAILER' => 'log', 'PUSH_GATEWAY' => 'disabled'];
        foreach ($required as $key => $expected) {
            if (($env[$key] ?? null) !== $expected) {
                throw new RuntimeException('B12 isolated environment configuration invalid.');
            }
        }
        if (! is_string($env['APP_KEY'] ?? null) || $env['APP_KEY'] === '' || ! empty($env['DB_URL']) || ! empty($env['DB_SOCKET'])
            || ! is_string($env['APP_URL'] ?? null) || preg_match('~\Ahttp://127\.0\.0\.1:[1-9][0-9]{0,4}\z~D', $env['APP_URL']) !== 1) {
            throw new RuntimeException('B12 isolated keys or network configuration invalid.');
        }

        return ['database' => $name, 'user' => $user];
    }
}
