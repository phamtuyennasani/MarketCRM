<?php

namespace Tests\Unit\Shared;

use App\Console\Commands\CheckDatabase;
use App\Support\Database\MySqlNativeForeignKeys;
use Illuminate\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

class MySqlNativeForeignKeysTest extends TestCase
{
    #[DataProvider('nativeValues')]
    public function test_inspection_uses_only_read_queries_and_requires_native_checks(mixed $native, ?bool $expected): void
    {
        $connection = $this->connection($native);
        $requirements = new MySqlNativeForeignKeys;
        $settings = $requirements->inspect($connection);
        $this->assertSame(['server_version' => '9.6.0', 'native_foreign_keys' => $expected, 'foreign_key_checks' => true], $settings);
        if ($expected !== true) {
            $this->expectException(LogicException::class);
            $this->expectExceptionMessage(MySqlNativeForeignKeys::FIX_HINT);
        }
        $requirements->assertSafe($settings);
    }

    public static function nativeValues(): array
    {
        return ['integer one' => [1, true], 'string one' => ['1', true], 'ON' => ['ON', true],
            'integer zero' => [0, false], 'OFF' => ['OFF', false], 'unknown spelling' => ['enabled', false],
            'missing variable' => [null, null]];
    }

    #[DataProvider('unsupportedVersions')]
    public function test_a_different_server_version_is_not_accepted_as_pinned_96(string $version): void
    {
        $requirements = new MySqlNativeForeignKeys;
        $settings = $requirements->inspect($this->connection('ON', $version));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('pinned MySQL 9.6.0');
        $requirements->assertSafe($settings);
    }

    public static function unsupportedVersions(): array
    {
        return [['8.4.13'], ['9.6.01'], ['9.7.0'], ['10.6.0-MariaDB']];
    }

    public function test_native_mode_does_not_mask_disabled_session_checks(): void
    {
        $requirements = new MySqlNativeForeignKeys;
        $settings = $requirements->inspect($this->connection('ON', checks: 0));
        $this->assertFalse($settings['foreign_key_checks']);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('FOREIGN_KEY_CHECKS must be 1');
        $requirements->assertSafe($settings);
    }

    public function test_release_diagnostic_returns_failure_and_an_operator_hint_without_changing_a_server(): void
    {
        $result = $this->command($this->connection('OFF'));
        $this->assertSame(1, $result['code']);
        $this->assertStringContainsString('OFF', $result['output']);
        $this->assertStringContainsString(MySqlNativeForeignKeys::FIX_HINT, $result['output']);
    }

    public function test_release_diagnostic_succeeds_only_after_actual_readback_is_on(): void
    {
        $result = $this->command($this->connection('ON'));
        $this->assertSame(0, $result['code']);
        $this->assertStringContainsString('preflight passed', $result['output']);
    }

    #[DataProvider('connectionFailures')]
    public function test_connection_errors_do_not_disclose_credentials_or_private_endpoints(string $exceptionClass): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->once())->method('selectOne')->willThrowException(new $exceptionClass('credential-marker@private-host'));
        $result = $this->command($connection);
        $this->assertSame(1, $result['code']);
        $this->assertStringNotContainsString('credential-marker', $result['output']);
        $this->assertStringNotContainsString('private-host', $result['output']);
        $this->assertStringContainsString('No server setting was changed', $result['output']);
    }

    public static function connectionFailures(): array
    {
        return [[RuntimeException::class], [LogicException::class]];
    }

    private function connection(mixed $native, string $version = '9.6.0', mixed $checks = '1'): ConnectionInterface
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $queries = [
            ['SELECT VERSION() AS server_version, @@SESSION.foreign_key_checks AS foreign_key_checks', (object) ['server_version' => $version, 'foreign_key_checks' => $checks]],
            ["SHOW GLOBAL VARIABLES LIKE 'innodb_native_foreign_keys'", $native === null ? null : (object) ['Value' => $native]],
        ];
        $connection->expects($this->exactly(2))->method('selectOne')->willReturnCallback(function (string $query) use (&$queries): ?object {
            [$expected, $row] = array_shift($queries);
            $this->assertSame($expected, $query, 'Preflight must never send SET, DDL, DML, or a restart request.');

            return $row;
        });

        return $connection;
    }

    /** @return array{code:int,output:string} */
    private function command(ConnectionInterface $connection): array
    {
        $previous = DB::getFacadeRoot();
        $manager = new class($connection)
        {
            public function __construct(private ConnectionInterface $connection) {}

            public function connection(string $name): ConnectionInterface
            {
                if ($name !== 'mysql') {
                    throw new RuntimeException('Unexpected diagnostic connection.');
                }

                return $this->connection;
            }
        };
        DB::swap($manager);
        $command = new CheckDatabase;
        $command->setLaravel(new class extends Container
        {
            public function runningUnitTests(): bool
            {
                return true;
            }
        });
        $tester = new CommandTester($command);
        try {
            return ['code' => $tester->execute([]), 'output' => $tester->getDisplay()];
        } finally {
            DB::clearResolvedInstance('db');
            if ($previous !== null) {
                DB::swap($previous);
            }
        }
    }
}
