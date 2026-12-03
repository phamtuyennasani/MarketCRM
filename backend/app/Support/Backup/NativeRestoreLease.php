<?php

declare(strict_types=1);

namespace App\Support\Backup;

use PDO;

/** Serializes the exact guarded restore target, without changing application rows. */
final class NativeRestoreLease
{
    private string $name;

    private bool $held = false;

    public function __construct(private PDO $target, private BackupConfig $config, private RestoreGuard $guard)
    {
        if (! in_array($config->values['profile'], ['core', 'full'], true)) {
            throw new BackupFailure('BR01', 2, 'Native restore lease requires an explicit owned profile.');
        }
        $identity = $guard->identity($target, $config, 'target');
        $this->name = 'crm-backup:'.substr(hash('sha256', $identity['server_uuid'].'|'.$identity['db']), 0, 48);
        $query = $target->prepare('SELECT GET_LOCK(?,0)');
        $query->execute([$this->name]);
        if ((string) $query->fetchColumn() !== '1') {
            throw new BackupFailure('BR01', 2, 'Another process owns the native restore target.');
        }
        $this->held = true;
    }

    public function assertOwned(): void
    {
        $this->guard->identity($this->target, $this->config, 'target');
        $query = $this->target->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');
        $query->execute([$this->name]);
        if (! $this->held || (string) $query->fetchColumn() !== '1') {
            throw new BackupFailure('BR01', 2, 'Native restore target lease was lost.');
        }
    }

    public function release(): void
    {
        if ($this->held) {
            $query = $this->target->prepare('SELECT RELEASE_LOCK(?)');
            $query->execute([$this->name]);
            $this->held = false;
        }
    }

    public function __destruct()
    {
        $this->release();
    }
}
