<?php

namespace Tests\Unit\Backup;

use App\Support\Backup\BackupBundle;
use App\Support\Backup\BackupConfig;
use App\Support\Backup\BackupFailure;
use App\Support\Backup\BackupPaths;
use App\Support\Backup\NativeRestoreLease;
use App\Support\Backup\RestoreGuard;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

class RestoreGuardNativeForeignKeysTest extends TestCase
{
    #[DataProvider('unsafeModes')]
    public function test_off_missing_or_disabled_session_is_rejected_before_any_mutation(?string $native, int $session, bool $scoped): void
    {
        $pdo = new NativeGuardPdo;
        $pdo->native = $native;
        $pdo->session = $session;
        try {
            (new RestoreGuard)->identity($pdo, $this->config(), 'target', $scoped);
            $this->fail('Unsafe native/session mode must reject before mutation.');
        } catch (BackupFailure $error) {
            $this->assertSame(2, $error->exitCode);
            $this->assertSame([], $pdo->mutations);
        }
    }

    public static function unsafeModes(): array
    {
        return ['off' => ['OFF', 1, false], 'missing' => [null, 1, false], 'session disabled' => ['ON', 0, false],
            'scoped cleanup still rejects off' => ['OFF', 0, true], 'scoped cleanup still rejects missing' => [null, 0, true]];
    }

    public function test_native_on_and_normal_session_are_recorded_as_actual_boolean_metadata(): void
    {
        $result = (new RestoreGuard)->identity(new NativeGuardPdo, $this->config(), 'target');
        $this->assertTrue($result['innodb_native_foreign_keys']);
        $this->assertTrue($result['foreign_key_checks']);
    }

    public function test_scoped_target_cleanup_can_read_identity_while_only_session_fk_checks_are_temporarily_disabled(): void
    {
        $pdo = new NativeGuardPdo;
        $pdo->session = 0;
        $result = (new RestoreGuard)->identity($pdo, $this->config(), 'target', allowScopedForeignKeyChecksDisabled: true);
        $this->assertTrue($result['innodb_native_foreign_keys']);
        $this->assertFalse($result['foreign_key_checks']);
    }

    public function test_the_temporary_cleanup_exemption_cannot_be_used_for_source_reads(): void
    {
        $this->expectException(BackupFailure::class);
        (new RestoreGuard)->identity(new NativeGuardPdo, $this->config(), 'source', allowScopedForeignKeyChecksDisabled: true);
    }

    public function test_owned_reset_with_native_off_does_not_even_disable_session_checks_or_drop_tables(): void
    {
        // Use the real OS temp directory; parent symlinks remain forbidden.
        $temporaryRoot = realpath(sys_get_temp_dir());
        $this->assertNotFalse($temporaryRoot);
        $directory = $temporaryRoot.'/marketcrm-native-reset-'.bin2hex(random_bytes(8));
        BackupPaths::mkdir($directory);
        $id = '12345678-1234-4234-8234-123456789012';
        $marker = $directory.'/marker.json';
        BackupPaths::writeJson($marker, ['backup_id' => $id, 'database' => ['db' => 'marketcrm_restore_test', 'account' => 'restore@127.0.0.1', 'server_uuid' => '11111111-1111-4111-8111-111111111111']]);
        $pdo = new NativeGuardPdo;
        $pdo->native = 'OFF';
        try {
            try {
                (new ReflectionMethod(BackupBundle::class, 'resetOwned'))->invoke(new BackupBundle($this->config()), $pdo, $marker, $id);
                $this->fail('Owned marker must not bypass native mode.');
            } catch (BackupFailure $error) {
                $this->assertSame(2, $error->exitCode);
                $this->assertStringContainsString('native InnoDB foreign keys ON', $error->getMessage());
                $this->assertSame([], $pdo->mutations);
                $this->assertSame(1, $pdo->session);
            }
        } finally {
            unlink($marker);
            rmdir($directory);
        }
    }

    public function test_owned_reset_keeps_native_and_session_checks_on_when_owned_drop_fails(): void
    {
        $temporaryRoot = realpath(sys_get_temp_dir());
        $this->assertNotFalse($temporaryRoot);
        $directory = $temporaryRoot.'/marketcrm-native-reset-finally-'.bin2hex(random_bytes(8));
        BackupPaths::mkdir($directory);
        $id = '12345678-1234-4234-8234-123456789012';
        $marker = $directory.'/marker.json';
        BackupPaths::writeJson($marker, ['backup_id' => $id, 'database' => ['db' => 'marketcrm_restore_test', 'account' => 'restore@127.0.0.1', 'server_uuid' => '11111111-1111-4111-8111-111111111111']]);
        $pdo = new NativeGuardPdo;
        $pdo->failDrop = true;
        try {
            try {
                $bundle = new BackupBundle($this->config());
                (new ReflectionProperty(BackupBundle::class, 'restoreLease'))->setValue($bundle, new NativeRestoreLease($pdo, $this->config(), new RestoreGuard));
                (new ReflectionMethod(BackupBundle::class, 'resetOwned'))->invoke($bundle, $pdo, $marker, $id);
                $this->fail('Expected the injected DROP failure.');
            } catch (RuntimeException $error) {
                $this->assertSame('Injected owned DROP failure.', $error->getMessage());
                $this->assertSame(['DROP TABLE `fixture_table`'], $pdo->mutations);
                $this->assertSame(1, $pdo->session);
                $this->assertSame('ON', $pdo->native);
            }
        } finally {
            unlink($marker);
            rmdir($directory);
        }
    }

    private function config(): BackupConfig
    {
        return new BackupConfig(['profile' => 'core', 'source' => ['database' => ['name' => 'marketcrm_source_test', 'account' => 'source@127.0.0.1', 'port' => 3306]],
            'target' => ['database' => ['name' => 'marketcrm_restore_test', 'account' => 'restore@127.0.0.1', 'port' => 3306]],
            'guards' => ['denied_target_databases' => ['marketcrm_dev', 'mysql', 'information_schema'], 'allow_reset_owned_target' => true]], __FILE__, dirname(__DIR__, 4));
    }
}

class NativeGuardPdo extends PDO
{
    public ?string $native = 'ON';

    public int $session = 1;

    public array $mutations = [];

    public bool $failDrop = false;

    public function __construct() {}

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (str_starts_with($query, 'SELECT 1 FROM ')) {
            $error = new PDOException('Protected schema denied.');
            $error->errorInfo = ['42000', 1142, 'Protected schema denied.'];
            throw $error;
        }

        return new NativeGuardStatement($this, $query);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new NativeGuardStatement($this, $query);
    }

    public function exec(string $statement): int|false
    {
        $this->mutations[] = $statement;
        if ($statement === 'SET SESSION FOREIGN_KEY_CHECKS=0') {
            $this->session = 0;
        } elseif ($statement === 'SET SESSION FOREIGN_KEY_CHECKS=1') {
            $this->session = 1;
        } elseif (str_starts_with($statement, 'DROP ') && $this->failDrop) {
            throw new RuntimeException('Injected owned DROP failure.');
        }

        return 0;
    }
}

class NativeGuardStatement extends PDOStatement
{
    public function __construct(private NativeGuardPdo $connection, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_starts_with($this->sql, 'SHOW GLOBAL')) {
            return $this->connection->native === null ? false : ['Variable_name' => 'innodb_native_foreign_keys', 'Value' => $this->connection->native];
        }

        return ['db' => 'marketcrm_restore_test', 'account' => 'restore@127.0.0.1', 'server_version' => '9.6.0', 'port' => '3306',
            'server_uuid' => '11111111-1111-4111-8111-111111111111', 'isolation_level' => 'READ-COMMITTED', 'time_zone' => '+00:00',
            'sql_mode' => 'STRICT_TRANS_TABLES', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_ai_ci', 'foreign_key_checks' => $this->connection->session];
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_starts_with($this->sql, 'SELECT TABLE_NAME,CONSTRAINT_NAME')) {
            return [];
        }
        if (str_starts_with($this->sql, 'SELECT TABLE_NAME FROM')) {
            return ['fixture_table'];
        }
        if (str_starts_with($this->sql, 'SELECT TABLE_NAME,TABLE_TYPE')) {
            return [['TABLE_NAME' => 'fixture_table', 'TABLE_TYPE' => 'BASE TABLE']];
        }

        return ['GRANT USAGE ON *.* TO `restore`@`127.0.0.1`', 'GRANT ALL PRIVILEGES ON `marketcrm_restore_test`.* TO `restore`@`127.0.0.1`'];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return str_starts_with($this->sql, 'SELECT COUNT(*)') ? 0 : $this->connection->session;
    }
}
