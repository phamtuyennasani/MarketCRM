<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Symfony\Component\Process\Process;

final class BackupPaths
{
    /** @param list<string> $paths */
    public static function assertNoReparsePaths(array $paths): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            foreach ($paths as $path) {
                self::canonical($path, is_dir($path));
            }

            return;
        }
        $process = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-File', dirname(__DIR__, 4).'/scripts/backup/private-acl.ps1',
            '-LiteralPath', dirname(__DIR__, 4), '-Mode', 'ReparseBatch'], input: json_encode($paths, JSON_THROW_ON_ERROR));
        $process->setTimeout(180);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new BackupFailure('BR01', 2, 'Source inventory contains an unavailable path or reparse point.');
        }
    }

    public static function read(string $path): string
    {
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new BackupFailure('BR13', 3, 'Cannot read a required private artifact.');
        }

        return $bytes;
    }

    public static function sha(string $path): string
    {
        $sha = hash_file('sha256', $path);
        if ($sha === false) {
            throw new BackupFailure('BR13', 3, 'Cannot hash a required artifact.');
        }

        return $sha;
    }

    public static function size(string $path): int
    {
        $bytes = filesize($path);
        if ($bytes === false) {
            throw new BackupFailure('BR13', 3, 'Cannot stat a required artifact.');
        }

        return $bytes;
    }

    public static function canonical(string $path, bool $directory = true): string
    {
        if ($path === '' || str_contains($path, "\0") || ! preg_match('~\A(?:[A-Za-z]:[/\\\\]|/)~D', $path) || str_starts_with($path, '\\\\') || str_starts_with($path, '//')) {
            throw new BackupFailure('BR01', 2, 'An absolute local path is required.');
        }
        $real = realpath($path);
        if ($real === false || ($directory ? ! is_dir($real) : ! is_file($real))) {
            throw new BackupFailure('BR01', 2, 'A required path does not exist.');
        }
        $walk = $real;
        $original = str_replace('\\', '/', $path);
        if (preg_match('~(?:^|/)\.\.(?:/|$)~', $original)) {
            throw new BackupFailure('BR01', 2, 'Parent path traversal is not accepted.');
        }
        // Inspect the supplied path as well as its realpath: realpath alone hides junctions.
        foreach ([$path, $real] as $candidate) {
            while (($parent = dirname($candidate)) !== $candidate) {
                if (is_link($candidate)) {
                    throw new BackupFailure('BR01', 2, 'Symlinks and junctions are not accepted.');
                }
                $candidate = $parent;
            }
        }
        if (PHP_OS_FAMILY === 'Windows') {
            self::acl($walk, false, true);
        }

        return rtrim(str_replace('\\', '/', $real), '/');
    }

    public static function within(string $path, string $root): bool
    {
        $a = rtrim(str_replace('\\', '/', $path), '/');
        $b = rtrim(str_replace('\\', '/', $root), '/');
        if (PHP_OS_FAMILY === 'Windows') {
            $a = strtolower($a);
            $b = strtolower($b);
        }

        return $a === $b || str_starts_with($a, $b.'/');
    }

    public static function relative(string $path): string
    {
        if ($path === '' || str_contains($path, '\\') || preg_match('~[\x00-\x1f:]|(?:^|/)\.\.?(?:/|$)|^/|//~', $path)) {
            throw new BackupFailure('BR13', 5, 'Unsafe bundle-relative path.');
        }

        return $path;
    }

    public static function child(string $root, string $relative, bool $mustExist = false): string
    {
        $path = $root.'/'.self::relative($relative);
        $ancestor = $path;
        while (! file_exists($ancestor) && ! is_link($ancestor)) {
            $next = dirname($ancestor);
            if ($next === $ancestor) {
                throw new BackupFailure('BR01', 2, 'Cannot resolve guarded path.');
            }
            $ancestor = $next;
        }
        $real = self::canonical($ancestor, is_dir($ancestor));
        if (! self::within($real, $root) || ($mustExist && ! is_file($path))) {
            throw new BackupFailure('BR13', 5, 'Bundle path escapes its approved root or is missing.');
        }

        return $path;
    }

    public static function mkdir(string $path): void
    {
        if (! is_dir($path) && ! mkdir($path, 0700, true)) {
            throw new BackupFailure('BR13', 3, 'Cannot create private run directory.');
        }
        self::restrict($path);
    }

    public static function restrict(string $path): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::acl($path, true);
        } elseif (! chmod($path, is_dir($path) ? 0700 : 0600)) {
            throw new BackupFailure('BR01', 2, 'Cannot restrict private path permissions.');
        }
    }

    public static function assertPrivate(string $path): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::acl($path, false);
        } elseif ((fileperms($path) & 0077) !== 0 || (function_exists('posix_geteuid') && fileowner($path) !== posix_geteuid())) {
            throw new BackupFailure('BR01', 2, 'Private path must be owned by the current account and owner-only.');
        }
    }

    /**
     * @param array<array-key,mixed> $data */
    public static function writeJson(string $path, array $data): void
    {
        $bytes = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        self::write($path, $bytes);
    }

    public static function write(string $path, string $bytes): void
    {
        $handle = fopen($path, 'xb');
        if ($handle === false) {
            throw new BackupFailure('BR13', 3, 'Cannot exclusively create a private artifact.');
        }
        try {
            self::restrict($path);
            $offset = 0;
            while ($offset < strlen($bytes)) {
                $written = fwrite($handle, substr($bytes, $offset));
                if ($written === false || $written === 0) {
                    throw new BackupFailure('BR13', 3, 'Artifact write did not complete.');
                }
                $offset += $written;
            }
            if (! fflush($handle) || (function_exists('fsync') && ! fsync($handle))) {
                throw new BackupFailure('BR13', 3, 'Artifact flush did not complete.');
            }
        } finally {
            fclose($handle);
        }
    }

    private static function acl(string $path, bool $apply, bool $reparseOnly = false): void
    {
        $script = dirname(__DIR__, 4).'/scripts/backup/private-acl.ps1';
        $process = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-File', $script, '-LiteralPath', $path,
            '-Mode', $reparseOnly ? 'Reparse' : ($apply ? 'Apply' : 'Check')]);
        $process->setTimeout(30);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new BackupFailure('BR01', 2, 'Windows private ACL or reparse-point check failed.');
        }
    }
}
