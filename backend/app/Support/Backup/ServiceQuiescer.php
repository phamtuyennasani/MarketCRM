<?php

declare(strict_types=1);

namespace App\Support\Backup;

use PDO;
use Symfony\Component\Process\Process;
use Throwable;

/** Cooperative service adapter; never kills a PID or matches a process name. */
final class ServiceQuiescer
{
    private ?PDO $lockConnection = null;

    /** @var array<string,mixed>|null */
    private ?array $before = null;

    private bool $requested = false;

    public function __construct(private BackupConfig $config, private RestoreGuard $guard, private string $runDirectory) {}

    /**
     * @return array<string,mixed> */
    public function status(): array
    {
        $state = json_decode(BackupPaths::read($this->config->values['services']['state_file']), true, 64, JSON_THROW_ON_ERROR);
        BackupConfig::keys($state, ['format_version', 'owner_id', 'source_database', 'source_private_storage_root', 'controller_argv', 'processes', 'admission_closed']);
        if ($state['format_version'] !== 1 || ! self::uuid($state['owner_id']) || $state['source_database'] !== $this->config->values['source']['database']['name']
            || BackupPaths::canonical($state['source_private_storage_root']) !== $this->config->values['source']['private_storage_root']
            || ! is_array($state['processes']) || ! array_is_list($state['processes']) || ! is_bool($state['admission_closed'])) {
            throw new BackupFailure('BR12', 6, 'Owned service state does not match this source.');
        }
        $roles = [];
        foreach ($state['processes'] as $entry) {
            BackupConfig::keys($entry, ['role', 'pid', 'argv', 'cwd', 'creation_token', 'running']);
            if (! in_array($entry['role'], ['web', 'worker', 'scheduler'], true) || in_array($entry['role'], $roles, true) || ! is_bool($entry['running'])
                || ! is_array($entry['argv']) || ! array_is_list($entry['argv']) || count($entry['argv']) < 2) {
                throw new BackupFailure('BR12', 6, 'Owned service descriptor is invalid.');
            }
            $roles[] = $entry['role'];
            foreach ($entry['argv'] as $argument) {
                BackupConfig::text($argument);
            }
            BackupPaths::canonical($entry['cwd']);
            if ($entry['running']) {
                if (! is_int($entry['pid']) || $entry['pid'] <= 0 || ! is_string($entry['creation_token']) || ! hash_equals($entry['creation_token'], self::processIdentity($entry['pid']))) {
                    throw new BackupFailure('BR12', 6, 'Owned process identity changed or the process is unavailable.');
                }
            } elseif ($entry['pid'] !== null || $entry['creation_token'] !== null) {
                throw new BackupFailure('BR12', 6, 'A stopped service must not carry a live PID claim.');
            }
        }
        if ($state['processes'] === []) {
            if ($this->config->values['source']['purpose'] !== 'isolated_fixture' || $state['admission_closed'] !== true || $state['controller_argv'] !== []) {
                throw new BackupFailure('BR12', 6, 'An empty service set is only valid for a closed isolated fixture.');
            }
        } else {
            BackupConfig::stringList($state['controller_argv']);
            if (count($state['controller_argv']) < 2 || BackupPaths::canonical($state['controller_argv'][0], false) !== $this->config->values['runtime']['php_binary']) {
                throw new BackupFailure('BR12', 6, 'Controller must use the selected PHP runtime.');
            }
            $script = BackupPaths::canonical($state['controller_argv'][1], false);
            if (! BackupPaths::within($script, $this->config->repository.'/scripts/backup')) {
                throw new BackupFailure('BR12', 6, 'Controller must be a reviewed backup adapter in this checkout.');
            }
        }

        return $state;
    }

    /**
     * @return array<string,mixed> */
    public function quiesce(): array
    {
        $this->before = $this->status();
        $this->requested = true;
        if ($this->before['processes'] !== []) {
            $this->control('quiesce');
        }
        $now = $this->status();
        if ($now['owner_id'] !== $this->before['owner_id'] || ! $now['admission_closed'] || array_filter($now['processes'], fn ($p): bool => $p['running']) !== []) {
            throw new BackupFailure('BR12', 6, 'Writers/uploads/scheduler have not drained and stopped.');
        }
        foreach ($this->before['processes'] as $entry) {
            if ($entry['running'] && self::sameOwnedProcessIsAlive($entry['pid'], $entry['creation_token'])) {
                throw new BackupFailure('BR12', 6, 'Controller marked a process stopped but its owned process is still alive.');
            }
        }
        $this->lockConnection = $this->guard->connect($this->config, 'source');
        $this->lockConnection->exec('SET SESSION lock_wait_timeout='.$this->config->values['services']['drain_timeout_seconds']);
        $tables = DatabaseSnapshot::query($this->lockConnection, 'SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND TABLE_TYPE=\'BASE TABLE\' ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_COLUMN);
        if ($tables === []) {
            throw new BackupFailure('BR02', 7, 'The fixture database is empty.');
        }
        // Schema-local READ locks prevent concurrent writes/DDL while dump,
        // read snapshot and immutable file copy run on separate connections.
        // Never start a transaction on this connection: it would release locks.
        $this->lockConnection->exec('LOCK TABLES '.implode(',', array_map(fn ($name): string => RestoreGuard::identifier($name).' READ', $tables)));

        return ['adapter' => 'owned_local_processes', 'before' => $this->summary($this->before), 'quiesced_at' => self::now(),
            'locked_table_count' => count($tables), 'source_services_resumed' => 'NOT_RUN'];
    }

    /**
     * @return array<string,mixed> */
    public function resume(): array
    {
        $unlockFailed = false;
        try {
            if ($this->lockConnection !== null) {
                $this->lockConnection->exec('UNLOCK TABLES');
            }
        } catch (Throwable) {
            $unlockFailed = true;
        } finally {
            // Disconnect releases server locks even when UNLOCK lost its socket.
            // Service admission must still be restored after a failed unlock.
            $this->lockConnection = null;
        }
        if (! $this->requested || $this->before === null) {
            return ['status' => 'NOT_REQUIRED'];
        }
        if ($this->before['processes'] !== []) {
            $this->control('resume');
        }
        $after = $this->status();
        $expected = array_column($this->before['processes'], 'running', 'role');
        if ($after['admission_closed'] !== $this->before['admission_closed'] || array_column($after['processes'], 'running', 'role') !== $expected || $after['owner_id'] !== $this->before['owner_id']) {
            throw new BackupFailure('BR12', 6, 'Source services did not resume exactly their prior state.');
        }
        foreach ($after['processes'] as $index => $entry) {
            if ($entry['argv'] !== $this->before['processes'][$index]['argv'] || $entry['cwd'] !== $this->before['processes'][$index]['cwd']) {
                throw new BackupFailure('BR12', 6, 'Source service resumed with a different executable/environment command or working directory.');
            }
        }
        if ($unlockFailed) {
            throw new BackupFailure('BR12', 6, 'Source services resumed but database unlock could not be confirmed.');
        }

        return ['status' => 'PASS', 'resumed_at' => self::now(), 'after' => $this->summary($after)];
    }

    private function control(string $action): void
    {
        $argv = [];
        foreach ($this->before['controller_argv'] as $argument) {
            $argv[] = BackupConfig::text($argument);
        }
        $output = BackupProcess::run([...$argv, '--action', $action, '--timeout', (string) $this->config->values['services']['drain_timeout_seconds']],
            $this->config->repository, $this->runDirectory.'/services-'.$action.'-'.bin2hex(random_bytes(4)).'.log', 6, timeout: $this->config->values['services']['drain_timeout_seconds'] + 30);
        $result = json_decode($output, true, 32, JSON_THROW_ON_ERROR);
        if (($result['status'] ?? null) !== 'PASS' || ($result['owner_id'] ?? null) !== $this->before['owner_id']) {
            throw new BackupFailure('BR12', 6, 'Cooperative service controller did not confirm the owned operation.');
        }
    }

    /**
     * @param array<string,mixed> $state
     * @return array<string,mixed> */
    private function summary(array $state): array
    {
        return ['owner_id' => $state['owner_id'], 'admission_closed' => $state['admission_closed'], 'processes' => array_map(fn ($p): array => array_intersect_key($p, array_flip(['role', 'pid', 'running'])), $state['processes'])];
    }

    public static function processIdentity(int $pid): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $script = dirname(__DIR__, 4).'/scripts/backup/process-identity.ps1';
            $process = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-File', $script, '-ProcessId', (string) $pid]);
            $process->setTimeout(30);
            $process->run();
            if (! $process->isSuccessful()) {
                throw new BackupFailure('BR12', 6, 'Cannot verify owned process creation identity.');
            }

            return hash('sha256', trim($process->getOutput()));
        }
        $stat = @file_get_contents('/proc/'.$pid.'/stat');
        $command = @file_get_contents('/proc/'.$pid.'/cmdline');
        $executable = @readlink('/proc/'.$pid.'/exe');
        if ($stat === false || $command === false || $executable === false) {
            throw new BackupFailure('BR12', 6, 'Cannot verify owned process creation identity.');
        }
        $fields = explode(' ', substr($stat, strrpos($stat, ')') + 2));

        return hash('sha256', $pid.'|'.$fields[19].'|'.$executable.'|'.$command);
    }

    private static function sameOwnedProcessIsAlive(int $pid, string $creationToken): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $process = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-File', dirname(__DIR__, 4).'/scripts/backup/process-identity.ps1', '-ProcessId', (string) $pid]);
            $process->setTimeout(30);
            $process->run();
            if ($process->getExitCode() === 3) {
                return false;
            }
            if (! $process->isSuccessful()) {
                throw new BackupFailure('BR12', 6, 'Stopped process absence cannot be verified.');
            }

            return hash_equals($creationToken, hash('sha256', trim($process->getOutput())));
        }
        if (! is_dir('/proc/'.$pid)) {
            return false;
        }

        return hash_equals($creationToken, self::processIdentity($pid));
    }

    public static function uuid(mixed $value): bool
    {
        return is_string($value) && (bool) preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D', $value);
    }

    public static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
    }
}
