<?php

declare(strict_types=1);

use App\Support\Backup\BackupBundle;
use App\Support\Backup\BackupConfig;
use App\Support\Backup\BackupFailure;

$started = hrtime(true);
try {
    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException('Private backup IO failure.', 0, $severity, $file, $line);
    });
    require dirname(__DIR__).'/backend/vendor/autoload.php';
    $arguments = array_slice($argv, 1);
    $mode = array_shift($arguments);
    $options = [];
    while ($arguments !== []) {
        $name = array_shift($arguments);
        if (! in_array($name, ['--config', '--backup-id', '--retry-owned-target'], true) || isset($options[$name])) {
            throw new BackupFailure('BR01', 2, 'Unsupported or duplicate command-line option.');
        }
        if ($name === '--retry-owned-target') {
            $options[$name] = true;
        } else {
            $value = array_shift($arguments);
            if (! is_string($value) || $value === '' || str_starts_with($value, '--')) {
                throw new BackupFailure('BR01', 2, 'A command-line option value is missing.');
            }
            $options[$name] = $value;
        }
    }
    if (! in_array($mode, ['preflight', 'backup', 'restore-check', 'verify'], true) || ! isset($options['--config'])
        || (in_array($mode, ['restore-check', 'verify'], true) !== isset($options['--backup-id']))
        || (isset($options['--retry-owned-target']) && $mode !== 'restore-check')) {
        throw new BackupFailure('BR01', 2, 'Use preflight|backup|restore-check|verify --config PRIVATE_JSON; restore/verify require --backup-id UUID.');
    }
    $result = (new BackupBundle(BackupConfig::load($options['--config'])))->execute($mode, $options['--backup-id'] ?? null, $options['--retry-owned-target'] ?? false);
} catch (Throwable $error) {
    // Never print PDO/process exception messages, SQL bindings or environment.
    $result = ['phase' => in_array($mode ?? null, ['preflight', 'backup', 'restore-check', 'verify'], true) ? $mode : 'preflight', 'status' => 'FAILED',
        'exit_code' => $error instanceof BackupFailure ? $error->exitCode : 2, 'elapsed_ms' => intdiv(hrtime(true) - $started, 1000000),
        'checks' => [['id' => $error instanceof BackupFailure ? $error->checkId : 'BR01', 'status' => 'FAIL']]];
}
fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
exit($result['exit_code']);
