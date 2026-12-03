<?php

namespace Tests\Unit\Shared;

use LogicException;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Tests\Support\TestSandboxLease;

class TestSandboxLeaseTest extends TestCase
{
    private const string SERVER = '11111111-2222-4333-8444-555555555555';

    public function test_lock_key_is_a_64_character_physical_server_and_database_identity(): void
    {
        $key = TestSandboxLease::key(self::SERVER, 'marketcrm_harness_test');
        $this->assertSame(64, strlen($key));
        $this->assertSame($key, TestSandboxLease::key(strtoupper(self::SERVER), 'marketcrm_harness_test'));
        $this->assertNotSame($key, TestSandboxLease::key(self::SERVER, 'marketcrm_other_test'));
        $this->assertNotSame($key, TestSandboxLease::key('99999999-2222-4333-8444-555555555555', 'marketcrm_harness_test'));
    }

    #[DataProvider('protectedSchemas')]
    public function test_a_misconfigured_allowlist_cannot_make_a_dev_or_system_database_a_sandbox(string $name): void
    {
        $this->expectException(LogicException::class);
        TestSandboxLease::key(self::SERVER, $name);
    }

    public static function protectedSchemas(): array
    {
        return array_map(static fn ($name): array => [$name], ['marketcrm_dev', 'MARKETCRM_DEV', 'mysql', 'sys', 'information_schema', 'performance_schema']);
    }

    public function test_null_or_busy_mysql_lock_result_refuses_reset_without_retrying_under_another_key(): void
    {
        foreach ([null, '0'] as $result) {
            $pdo = new LeasePdoDouble;
            $pdo->claimResult = $result;
            try {
                $this->claim($pdo);
                $this->fail('Unavailable named lock must stop reset.');
            } catch (LogicException) {
                $this->assertSame(1, $pdo->claimCalls);
            }
        }
    }

    public function test_lease_connection_cannot_point_to_a_different_actual_database(): void
    {
        $pdo = new LeasePdoDouble;
        $pdo->database = 'marketcrm_other_test';
        $this->expectException(LogicException::class);
        $this->claim($pdo);
    }

    public function test_reentry_checks_lock_owner_without_incrementing_the_reentrant_get_lock_count(): void
    {
        $pdo = new LeasePdoDouble;
        $metadata = $this->claim($pdo);
        (new ReflectionMethod(TestSandboxLease::class, 'assertHeld'))->invoke(null, $pdo, $metadata);
        $this->assertSame(1, $pdo->claimCalls);
    }

    public function test_lost_lease_fails_instead_of_silently_reacquiring_after_a_framework_purge(): void
    {
        $pdo = new LeasePdoDouble;
        $metadata = $this->claim($pdo);
        $pdo->lockOwner = 'different-owner';
        try {
            (new ReflectionMethod(TestSandboxLease::class, 'assertHeld'))->invoke(null, $pdo, $metadata);
            $this->fail('A lost sandbox lease must be terminal for this process.');
        } catch (LogicException) {
            $this->assertSame(1, $pdo->claimCalls);
        }
    }

    private function claim(LeasePdoDouble $pdo): array
    {
        return (new ReflectionMethod(TestSandboxLease::class, 'claim'))->invoke(null, $pdo, TestSandboxLease::key(self::SERVER, 'marketcrm_harness_test'), self::SERVER, 'marketcrm_harness_test', 0);
    }
}

/** PDO protocol double only; real two-process MySQL coverage is a separate integration run. */
class LeasePdoDouble extends PDO
{
    public string $database = 'marketcrm_harness_test';

    public ?string $claimResult = '1';

    public string $lockOwner = '42';

    public int $claimCalls = 0;

    public function __construct() {}

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return new LeaseStatementDouble($this, $query);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new LeaseStatementDouble($this, $query);
    }
}

class LeaseStatementDouble extends PDOStatement
{
    public function __construct(private LeasePdoDouble $connection, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        if (str_contains($this->sql, 'GET_LOCK')) {
            $this->connection->claimCalls++;
        }

        return true;
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return str_contains($this->sql, '@@server_uuid')
            ? ['db' => $this->connection->database, 'server_uuid' => '11111111-2222-4333-8444-555555555555', 'lower_case_table_names' => 1, 'connection_id' => '42']
            : ['connection_id' => '42', 'lock_owner' => $this->connection->lockOwner];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->connection->claimResult;
    }
}
