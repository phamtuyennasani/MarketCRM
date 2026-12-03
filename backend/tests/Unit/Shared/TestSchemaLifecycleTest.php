<?php

namespace Tests\Unit\Shared;

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Builder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use LogicException;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\CommittedTestSchemaState;
use Tests\Support\TestSchemaLifecycle;
use Tests\Support\UsesCommittedTransferDatabase;

class TestSchemaLifecycleTest extends TestCase
{
    public function test_cleanup_failure_restores_foreign_keys_before_propagating_the_original_error(): void
    {
        [$connection, $builder] = $this->connection();
        $failure = new RuntimeException('delete failed');
        try {
            TestSchemaLifecycle::cleanFixtures($connection, function () use ($builder, $failure): void {
                $this->assertFalse($builder->enabled);
                throw $failure;
            });
            $this->fail('The original cleanup failure must be propagated.');
        } catch (RuntimeException $actual) {
            $this->assertSame($failure, $actual);
        }
        $this->assertTrue($builder->enabled);
        $this->assertSame(1, $builder->restores);
    }

    public function test_cleanup_rejects_a_wrapper_transaction_before_disabling_foreign_keys(): void
    {
        [$connection, $builder] = $this->connection(true);
        try {
            TestSchemaLifecycle::cleanFixtures($connection, fn () => $this->fail('Must not delete inside a wrapper transaction.'));
            $this->fail('An active PDO transaction must reject cleanup.');
        } catch (LogicException) {
            $this->assertTrue($builder->enabled);
            $this->assertSame(0, $builder->restores);
        }
    }

    public function test_a_failed_ddl_invalidates_shared_inventory_in_finally(): void
    {
        $identity = hash('sha256', random_bytes(32));
        CommittedTestSchemaState::markReady($identity, 'core', ['migrations', 'calendar_locks']);
        RefreshDatabaseState::$migrated = true;
        $before = CommittedTestSchemaState::generation($identity);
        try {
            TestSchemaLifecycle::runDdl($identity, static function (): void {
                throw new RuntimeException('partial DDL');
            });
            $this->fail('DDL failure must be propagated.');
        } catch (RuntimeException $failure) {
            $this->assertSame('partial DDL', $failure->getMessage());
        }
        $this->assertFalse(RefreshDatabaseState::$migrated);
        $this->assertGreaterThan($before, CommittedTestSchemaState::generation($identity));
        $this->assertTrue(CommittedTestSchemaState::needsRebuild($identity, 'core', true));
    }

    public function test_committed_fixtures_reject_both_transaction_traits_before_accessing_an_application(): void
    {
        $fixtures = [new class
        {
            use RefreshDatabase, UsesCommittedTransferDatabase;
        }, new class
        {
            use DatabaseTransactions, UsesCommittedTransferDatabase;
        }];
        foreach ($fixtures as $fixture) {
            try {
                $fixture->runDatabaseMigrations();
                $this->fail('Transaction traits cannot be mixed with committed cleanup.');
            } catch (LogicException $error) {
                $this->assertStringContainsString('without RefreshDatabase/DatabaseTransactions', $error->getMessage());
            }
        }
    }

    /** @return array{Connection, LifecycleSchemaDouble} */
    private function connection(bool $inTransaction = false): array
    {
        $pdo = new class($inTransaction) extends PDO
        {
            public function __construct(private bool $active) {}

            public function inTransaction(): bool
            {
                return $this->active;
            }
        };
        $connection = $this->getMockBuilder(Connection::class)->setConstructorArgs([$pdo])->onlyMethods(['selectOne', 'getSchemaBuilder'])->getMock();
        $builder = new LifecycleSchemaDouble($connection);
        $connection->method('selectOne')->willReturnCallback(fn () => (object) ['enabled' => $builder->enabled ? 1 : 0]);
        $connection->method('getSchemaBuilder')->willReturn($builder);

        return [$connection, $builder];
    }
}

class LifecycleSchemaDouble extends Builder
{
    public bool $enabled = true;

    public int $restores = 0;

    public function disableForeignKeyConstraints()
    {
        $this->enabled = false;

        return true;
    }

    public function enableForeignKeyConstraints()
    {
        $this->enabled = true;
        $this->restores++;

        return true;
    }
}
