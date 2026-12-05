<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use LogicException;

final class TestSchemaLifecycle
{
    /** Inventory belongs to this connection, even when its account can inspect other test schemas.
     * @return list<string>
     */
    public static function tableListing(Connection $connection): array
    {
        $schema = $connection->getDatabaseName();
        if (! is_string($schema) || $schema === '') {
            throw new LogicException('Test table inventory requires an explicit current database.');
        }

        return $connection->getSchemaBuilder()->getTableListing(schema: $schema, schemaQualified: false);
    }

    /** @template T @param Closure():T $operation @return T */
    public static function runDdl(string $identity, Closure $operation): mixed
    {
        self::invalidate($identity);
        try {
            return $operation();
        } finally {
            self::invalidate($identity);
        }
    }

    public static function invalidate(?string $identity = null): void
    {
        CommittedTestSchemaState::invalidate($identity);
        RefreshDatabaseState::$migrated = false;
    }

    public static function assertOutsideTransaction(Connection $connection): void
    {
        if ($connection->transactionLevel() !== 0 || $connection->getPdo()->inTransaction()) {
            throw new LogicException('DDL requires a committed fixture without a wrapper transaction; implicit commits are unsafe for RefreshDatabase tests.');
        }
    }

    /** Caller has already validated the database and process-owned lease. */
    public static function cleanFixtures(Connection $connection, Closure $deleteRows): void
    {
        self::assertOutsideTransaction($connection);
        if ((int) $connection->selectOne('SELECT @@SESSION.foreign_key_checks AS enabled')->enabled !== 1) {
            throw new LogicException('Committed cleanup must start with enabled foreign keys.');
        }
        try {
            $connection->getSchemaBuilder()->withoutForeignKeyConstraints($deleteRows);
        } finally {
            if ((int) $connection->selectOne('SELECT @@SESSION.foreign_key_checks AS enabled')->enabled !== 1) {
                throw new LogicException('Committed cleanup did not restore foreign-key checking.');
            }
        }
    }
}
