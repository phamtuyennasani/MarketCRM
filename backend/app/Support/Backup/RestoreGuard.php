<?php

declare(strict_types=1);

namespace App\Support\Backup;

use PDO;
use PDOException;

final class RestoreGuard
{
    public function connect(BackupConfig $config, string $side): PDO
    {
        $env = $config->environment($side);
        $db = $config->values[$side]['database'];
        try {
            $pdo = new PDO('mysql:host='.$db['host'].';port='.$db['port'].';dbname='.$db['name'].';charset=utf8mb4', $env['DB_USERNAME'], $env['DB_PASSWORD'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 10]);
            $pdo->exec("SET SESSION time_zone='+00:00', SESSION transaction_isolation='READ-COMMITTED'");
            $this->identity($pdo, $config, $side);

            return $pdo;
        } catch (PDOException) {
            throw new BackupFailure('BR01', 2, 'Cannot establish the guarded database connection.');
        }
    }

    /**
     * @return array<string,mixed> */
    public function identity(PDO $pdo, BackupConfig $config, string $side, bool $allowScopedForeignKeyChecksDisabled = false): array
    {
        if ($allowScopedForeignKeyChecksDisabled && $side !== 'target') {
            throw new BackupFailure('BR01', 2, 'Temporary foreign-key-check exemption is restricted to owned target cleanup.');
        }
        $actual = DatabaseSnapshot::query($pdo, 'SELECT DATABASE() AS db, CURRENT_USER() AS account, VERSION() AS server_version, @@port AS port, @@server_uuid AS server_uuid, @@transaction_isolation AS isolation_level, @@time_zone AS time_zone, @@sql_mode AS sql_mode, @@character_set_connection AS charset, @@collation_connection AS collation, @@SESSION.foreign_key_checks AS foreign_key_checks')->fetch(PDO::FETCH_ASSOC);
        if ($actual === false) {
            throw new BackupFailure('BR01', 2, 'Connected server did not return its required identity.');
        }
        $expected = $config->values[$side]['database'];
        if ($actual['db'] !== $expected['name'] || $actual['account'] !== $expected['account'] || (int) $actual['port'] !== $expected['port'] || ! preg_match('/\A9\.6\.0(?:$|[-+])/', $actual['server_version'])) {
            throw new BackupFailure('BR01', 2, 'Connected database/account/server differs from the configured identity.');
        }
        $native = DatabaseSnapshot::query($pdo, "SHOW GLOBAL VARIABLES LIKE 'innodb_native_foreign_keys'")->fetch(PDO::FETCH_ASSOC);
        $actual['innodb_native_foreign_keys'] = $native !== false && in_array($native['Value'] ?? null, [true, 1, '1', 'ON', 'on', 'TRUE', 'true'], true);
        $actual['foreign_key_checks'] = in_array($actual['foreign_key_checks'] ?? null, [true, 1, '1', 'ON', 'on', 'TRUE', 'true'], true);
        if (! $actual['innodb_native_foreign_keys'] || (! $actual['foreign_key_checks'] && ! $allowScopedForeignKeyChecksDisabled)) {
            throw new BackupFailure('BR01', 2, 'Backup/restore requires native InnoDB foreign keys ON and session foreign-key checks enabled.');
        }
        $grants = DatabaseSnapshot::query($pdo, 'SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
        if ($side === 'target') {
            $schema = preg_quote($expected['name'], '/');
            foreach ($grants as $grant) {
                if (! preg_match('/\AGRANT USAGE ON \*\.\* TO /', $grant)
                    && ! preg_match('/\AGRANT (?!.*(?:GRANT OPTION|PROXY)).+ ON `'.$schema.'`\.\* TO /', $grant)) {
                    throw new BackupFailure('BR01', 2, 'Restore account has privileges outside its own schema.');
                }
            }
            foreach (array_unique([...$config->values['guards']['denied_target_databases'], $config->values['source']['database']['name']]) as $denied) {
                // INFORMATION_SCHEMA is universally readable, with rows filtered
                // by grants. It is forbidden as a target, not a deny-SELECT probe.
                if ($denied === 'information_schema') {
                    continue;
                }
                $table = match ($denied) {
                    'mysql' => 'user', 'sys' => 'sys_config', 'performance_schema' => 'accounts', default => 'migrations',
                };
                try {
                    DatabaseSnapshot::query($pdo, 'SELECT 1 FROM '.self::identifier($denied).'.'.self::identifier($table).' LIMIT 0');
                    throw new BackupFailure('BR01', 2, 'Restore account can read a protected schema.');
                } catch (PDOException $error) {
                    if (! in_array((int) ($error->errorInfo[1] ?? 0), [1044, 1049, 1142], true)) {
                        throw new BackupFailure('BR01', 2, 'Protected-schema denial could not be proved.');
                    }
                }
            }
        }

        return $actual;
    }

    public function distinct(PDO $source, PDO $target, BackupConfig $config): void
    {
        $a = $this->identity($source, $config, 'source');
        $b = $this->identity($target, $config, 'target');
        if ($a['server_uuid'] === $b['server_uuid'] && strtolower($a['db']) === strtolower($b['db'])) {
            throw new BackupFailure('BR01', 2, 'Source and restore target resolve to the same schema.');
        }
    }

    public function emptyTarget(PDO $target, BackupConfig $config): void
    {
        $this->identity($target, $config, 'target');
        if ((int) DatabaseSnapshot::query($target, 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn() !== 0) {
            throw new BackupFailure('BR01', 2, 'Restore target must be empty; no implicit reset is permitted.');
        }
        $root = $config->values['target']['private_storage_root'];
        if (array_values(array_diff(scandir($root), ['.', '..'])) !== []) {
            throw new BackupFailure('BR01', 2, 'Restore private storage must be empty.');
        }
    }

    public static function identifier(string $value): string
    {
        if (! preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,63}\z/D', $value)) {
            throw new BackupFailure('BR01', 2, 'Unsafe SQL identifier.');
        }

        return '`'.$value.'`';
    }
}
