<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Symfony\Component\Process\Process;
use Throwable;

final class BackupProcess
{
    /**
     * @param list<string> $argv
     * @param array<string,string|false> $environment
     * @param resource|null $input */
    public static function run(array $argv, string $cwd, string $log, int $failureCode, mixed $input = null, array $environment = [], int $timeout = 600): string
    {
        $handle = fopen($log, 'xb');
        if ($handle === false) {
            throw new BackupFailure('BR13', 3, 'Cannot create private process log.');
        }
        try {
            BackupPaths::restrict($log);
            $process = new Process($argv, $cwd, $environment, $input, $timeout);
            $output = '';
            $process->run(static function (string $type, string $bytes) use ($handle, &$output): void {
                if (fwrite($handle, $bytes) !== strlen($bytes)) {
                    throw new BackupFailure('BR13', 3, 'Private process log could not be written completely.');
                }
                if ($type === Process::OUT && strlen($output) < 1048576) {
                    $output .= $bytes;
                }
            });
            if (! $process->isSuccessful()) {
                throw new BackupFailure('BR12', $failureCode, 'Private subprocess failed; inspect the private run log.');
            }

            return $output;
        } catch (BackupFailure $error) {
            throw $error;
        } catch (Throwable) {
            throw new BackupFailure('BR12', $failureCode, 'Private subprocess could not complete.');
        } finally {
            if (isset($process) && $process->isRunning()) {
                $process->stop(3);
            }
            fclose($handle);
        }
    }
}
