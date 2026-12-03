<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\MySqlConnector;
use Illuminate\Support\Facades\DB;
use LogicException;
use PDO;
use Throwable;

/** Reset-owner lease. Business/concurrency workers must not acquire this lease. */
final class TestSandboxLease
{
    /** @var array<string,array{pdo:PDO,metadata:array{key:string,server_uuid:string,database:string,connection_id:string,pid:int}}> */
    private static array $held = [];

    /** @return array{key:string,server_uuid:string,database:string,connection_id:string,pid:int} */
    public static function acquire(?Connection $connection = null, int $waitSeconds = 0): array
    {
        $connection ??= DB::connection();
        self::assertSchemaAllowed($connection->getDatabaseName());
        app(TestDatabaseGuard::class)->assertSafe($connection->getName());
        if ($waitSeconds < 0 || $waitSeconds > 30 || $connection->transactionLevel() !== 0) {
            throw new LogicException('Sandbox reset lease requires transaction level zero and a wait between 0 and 30 seconds.');
        }
        $actual = $connection->selectOne('SELECT DATABASE() AS db, @@server_uuid AS server_uuid, @@lower_case_table_names AS lower_case_table_names');
        if ($actual === null || ! is_string($actual->db) || ! is_string($actual->server_uuid)) {
            throw new LogicException('Cannot identify the actual test sandbox server/schema.');
        }
        $database = (int) $actual->lower_case_table_names > 0 ? strtolower($actual->db) : $actual->db;
        self::assertSchemaAllowed($database);
        $key = self::key($actual->server_uuid, $database);
        if (isset(self::$held[$key])) {
            self::assertHeld(self::$held[$key]['pdo'], self::$held[$key]['metadata']);

            return self::$held[$key]['metadata'];
        }
        $config = $connection->getConfig();
        // A persistent/framework PDO could outlive its intended process owner,
        // or be closed by DB::purge during migrate:fresh. This one is neither.
        $config['options'][PDO::ATTR_PERSISTENT] = false;
        $pdo = (new MySqlConnector)->connect($config);
        $metadata = self::claim($pdo, $key, $actual->server_uuid, $database, $waitSeconds);
        self::$held[$key] = ['pdo' => $pdo, 'metadata' => $metadata];

        return $metadata;
    }

    public static function key(string $serverUuid, string $database): string
    {
        self::assertSchemaAllowed($database);
        if (! preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/Di', $serverUuid)
            || ! preg_match('/\A[A-Za-z0-9_]{1,64}\z/D', $database)) {
            throw new LogicException('A real MySQL server UUID and schema name are required for the reset lease.');
        }

        // MySQL named locks have a 64-character limit. No host alias, profile,
        // credential or class name is allowed to split this physical sandbox.
        return hash('sha256', "marketcrm-test-sandbox-v1\0".strtolower($serverUuid)."\0".$database);
    }

    /** Verify an existing lease without acquiring one or changing the session.
     * @return array{key:string,server_uuid:string,database:string,connection_id:string,pid:int}
     */
    public static function verifyOwned(Connection $connection): array
    {
        self::assertSchemaAllowed($connection->getDatabaseName());
        $actual = $connection->selectOne('SELECT DATABASE() AS db, @@server_uuid AS server_uuid, @@lower_case_table_names AS lower_case_table_names');
        if ($actual === null || ! is_string($actual->db) || ! is_string($actual->server_uuid) || $actual->db !== $connection->getDatabaseName()) {
            throw new LogicException('Connected sandbox identity changed during an owned operation.');
        }
        $database = (int) $actual->lower_case_table_names > 0 ? strtolower($actual->db) : $actual->db;
        $key = self::key($actual->server_uuid, $database);
        if (! isset(self::$held[$key])) {
            throw new LogicException('No process-owned reset lease exists for this database.');
        }
        self::assertHeld(self::$held[$key]['pdo'], self::$held[$key]['metadata']);

        return self::$held[$key]['metadata'];
    }

    private static function assertSchemaAllowed(string $database): void
    {
        if (in_array(strtolower($database), ['marketcrm_dev', 'mysql', 'sys', 'information_schema', 'performance_schema'], true)) {
            throw new LogicException('A protected development/system schema cannot be a test sandbox, even if allowlisted.');
        }
    }

    /** @return array{key:string,server_uuid:string,database:string,connection_id:string,pid:int} */
    private static function claim(PDO $pdo, string $key, string $serverUuid, string $database, int $waitSeconds): array
    {
        $identityQuery = $pdo->query('SELECT DATABASE() AS db, @@server_uuid AS server_uuid, @@lower_case_table_names AS lower_case_table_names, CONNECTION_ID() AS connection_id');
        $actual = $identityQuery === false ? false : $identityQuery->fetch(PDO::FETCH_ASSOC);
        if ($actual === false || strtolower($actual['server_uuid']) !== strtolower($serverUuid)
            || ((int) $actual['lower_case_table_names'] > 0 ? strtolower($actual['db']) : $actual['db']) !== $database) {
            throw new LogicException('Dedicated lease connection differs from the guarded test database.');
        }
        $statement = $pdo->prepare('SELECT GET_LOCK(?, ?)');
        $statement->bindValue(1, $key);
        $statement->bindValue(2, $waitSeconds, PDO::PARAM_INT);
        $statement->execute();
        if ((string) $statement->fetchColumn() !== '1') {
            throw new LogicException('Another process owns this MySQL test sandbox; no reset or cleanup is allowed.');
        }
        $pid = getmypid();
        if (! is_int($pid) || $pid <= 0) {
            throw new LogicException('Cannot identify the reset-owner process.');
        }
        $metadata = ['key' => $key, 'server_uuid' => strtolower($serverUuid), 'database' => $database, 'connection_id' => (string) $actual['connection_id'], 'pid' => $pid];
        self::assertHeld($pdo, $metadata);

        return $metadata;
    }

    /** @param array{key:string,server_uuid:string,database:string,connection_id:string,pid:int} $metadata */
    private static function assertHeld(PDO $pdo, array $metadata): void
    {
        try {
            $statement = $pdo->prepare('SELECT CONNECTION_ID() AS connection_id, IS_USED_LOCK(?) AS lock_owner');
            $statement->execute([$metadata['key']]);
            $state = $statement->fetch(PDO::FETCH_ASSOC);
            if ($state === false || (string) $state['connection_id'] !== $metadata['connection_id'] || (string) $state['lock_owner'] !== $metadata['connection_id'] || $metadata['pid'] !== getmypid()) {
                throw new LogicException('The process no longer owns its sandbox reset lease.');
            }
        } catch (Throwable $error) {
            // Reacquiring could hide a reset by another process after connection
            // loss. Fail instead; the process must restart and rebuild its state.
            throw new LogicException('Sandbox reset lease was lost; refusing to reconnect, reset or clean.', previous: $error);
        }
    }
}
