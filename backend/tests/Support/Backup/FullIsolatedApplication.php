<?php

declare(strict_types=1);

namespace Tests\Support\Backup;

use App\Support\Backup\BackupConfig;
use App\Support\Backup\BackupFailure;
use Illuminate\Foundation\Application;

final class FullIsolatedApplication
{
    public static function boot(BackupConfig $config, string $side): Application
    {
        if ($config->values['profile'] !== 'full') {
            throw new BackupFailure('BR01', 2, 'Full bootstrap requires an explicit owned full profile.');
        }

        return OwnedIsolatedApplication::boot($config, $side);
    }

    /** @return array<string,string> */
    public static function environment(BackupConfig $config, string $side): array
    {
        if ($config->values['profile'] !== 'full') {
            throw new BackupFailure('BR01', 2, 'Full bootstrap requires an explicit owned full profile.');
        }

        return OwnedIsolatedApplication::environment($config, $side);
    }
}
