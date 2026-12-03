<?php

namespace Tests\Unit\Shared;

use App\Support\Database\MySqlNativeForeignKeys;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\MySqlConnection;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use LogicException;
use PHPUnit\Framework\TestCase;

class TestDatabaseNativeGuardTest extends TestCase
{
    public function test_a_local_environment_is_refused_without_any_diagnostic_or_reset_sql(): void
    {
        $connection = $this->createMock(MySqlConnection::class);
        $connection->expects($this->never())->method('selectOne');
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Refusing database reset');
        $this->guard($connection, 'local');
    }

    public function test_a_database_outside_the_allowlist_is_refused_before_native_diagnostics(): void
    {
        $connection = $this->connection('marketcrm_dev');
        $connection->expects($this->never())->method('selectOne');
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Refusing database reset');
        $this->guard($connection);
    }

    public function test_an_actual_database_mismatch_stops_before_native_diagnostics(): void
    {
        $connection = $this->connection();
        $connection->expects($this->once())->method('selectOne')->with('SELECT DATABASE() AS name')
            ->willReturn((object) ['name' => 'marketcrm_other_test']);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Connected database differs');
        $this->guard($connection);
    }

    public function test_native_off_stops_an_allowlisted_test_before_it_can_reset_anything(): void
    {
        $connection = $this->connection();
        $queries = [
            ['SELECT DATABASE() AS name', (object) ['name' => 'marketcrm_guard_test']],
            ['SELECT VERSION() AS server_version, @@SESSION.foreign_key_checks AS foreign_key_checks', (object) ['server_version' => '9.6.0', 'foreign_key_checks' => 1]],
            ["SHOW GLOBAL VARIABLES LIKE 'innodb_native_foreign_keys'", (object) ['Value' => 'OFF']],
        ];
        $connection->expects($this->exactly(3))->method('selectOne')->willReturnCallback(function (string $query) use (&$queries): object {
            [$expected, $row] = array_shift($queries);
            $this->assertSame($expected, $query, 'Identity must be checked before the read-only native preflight.');

            return $row;
        });
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(MySqlNativeForeignKeys::FIX_HINT);
        $this->guard($connection);
    }

    private function connection(string $database = 'marketcrm_guard_test'): MySqlConnection
    {
        $connection = $this->createMock(MySqlConnection::class);
        $connection->method('getDriverName')->willReturn('mysql');
        $connection->method('getDatabaseName')->willReturn($database);
        $connection->method('getConfig')->willReturnCallback(fn (string $key): ?string => $key === 'host' ? '127.0.0.1' : null);

        return $connection;
    }

    private function guard(MySqlConnection $connection, string $environment = 'testing'): void
    {
        $previousContainer = Container::getInstance();
        $previousFacadeApplication = Facade::getFacadeApplication();
        $previousDatabase = DB::getFacadeRoot();
        $app = new Application;
        $app->instance('env', $environment);
        $app->instance('config', new Repository(['crm' => ['test_hosts' => ['127.0.0.1'], 'test_databases' => ['marketcrm_guard_test']]]));
        Facade::setFacadeApplication($app);
        DB::swap(new class($connection)
        {
            public function __construct(private MySqlConnection $connection) {}

            public function connection(?string $name): MySqlConnection
            {
                return $this->connection;
            }
        });
        try {
            (new TestDatabaseGuard)->assertSafe();
        } finally {
            DB::clearResolvedInstance('db');
            Container::setInstance($previousContainer);
            Facade::setFacadeApplication($previousFacadeApplication);
            if ($previousDatabase !== null) {
                DB::swap($previousDatabase);
            }
        }
    }
}
