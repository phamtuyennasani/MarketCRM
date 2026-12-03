<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class WindowsCachePathsTest extends TestCase
{
    #[DataProvider('paths')]
    public function test_native_bootstrap_preserves_only_absolute_windows_cache_paths(string $path, bool $windowsAbsolute): void
    {
        $backend = dirname(__DIR__, 3);
        $environment = [];
        foreach (['APP_CONFIG_CACHE', 'APP_PACKAGES_CACHE', 'APP_SERVICES_CACHE', 'APP_EVENTS_CACHE', 'APP_ROUTES_CACHE'] as $key) {
            $environment[$key] = $path;
        }
        $process = new Process([PHP_BINARY, 'tests/Support/Backup/CachePathFixture.php'], $backend, $environment, timeout: 30);
        $process->run();
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $paths = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $expected = ($windowsAbsolute && PHP_OS_FAMILY === 'Windows') || str_starts_with($path, '/') ? $path : $backend.DIRECTORY_SEPARATOR.$path;
        self::assertCount(5, $paths);
        foreach ($paths as $actual) {
            self::assertSame($expected, $actual);
        }
    }

    public static function paths(): iterable
    {
        yield 'rooted-forward-drive' => ['C:/private/cache.php', true];
        yield 'rooted-backward-lowercase-drive' => ['c:\\private\\cache.php', true];
        yield 'drive-relative-stays-relative' => ['C:private/cache.php', false];
        yield 'ordinary-relative-stays-relative' => ['private/cache.php', false];
        yield 'posix-root-kept' => ['/private/cache.php', false];
    }
}
