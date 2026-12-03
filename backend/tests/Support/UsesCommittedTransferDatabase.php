<?php

namespace Tests\Support;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

/** Real committed fixtures; only the isolated test database is cleaned. */
trait UsesCommittedTransferDatabase
{
    public function runDatabaseMigrations(): void
    {
        if (array_intersect([RefreshDatabase::class, DatabaseTransactions::class], class_uses_recursive(static::class)) !== []) {
            throw new LogicException('Committed fixtures require the Illuminate test base without RefreshDatabase/DatabaseTransactions wrappers.');
        }
        app(TestDatabaseGuard::class)->assertSafe();
        $this->beforeRefreshingDatabase();
        $connection = DB::connection();
        $identity = TestSandboxLease::acquire($connection)['key'];
        $profile = (string) config('crm.schema_profile');
        try {
            if (CommittedTestSchemaState::needsRebuild($identity, $profile, RefreshDatabaseState::$migrated)) {
                TestSchemaLifecycle::invalidate($identity);
                $this->artisan('migrate:fresh', $this->migrateFreshUsing())->assertSuccessful();
                $this->app[Kernel::class]->setArtisan(null);
                $connection = DB::connection();
                TestSandboxLease::verifyOwned($connection);
                CommittedTestSchemaState::markReady($identity, $profile, $connection->getSchemaBuilder()->getTableListing(schemaQualified: false), CommittedTestSchemaState::generation($identity));
                RefreshDatabaseState::$migrated = true;
            }
            $this->clearCommittedTransferFixtures($identity, $profile);
            $this->afterRefreshingDatabase();
        } catch (Throwable $error) {
            TestSchemaLifecycle::invalidate($identity);
            throw $error;
        }

        $this->beforeApplicationDestroyed(function () use ($identity, $profile): void {
            try {
                $this->clearCommittedTransferFixtures($identity, $profile);
            } catch (Throwable $error) {
                TestSchemaLifecycle::invalidate($identity);
                throw $error;
            }
        });
    }

    private function clearCommittedTransferFixtures(string $identity, string $profile): void
    {
        // Guard runs before each cleanup, and test code never runs inside
        // a wrapper transaction: CommandRunner owns the real transaction.
        app(TestDatabaseGuard::class)->assertSafe();
        $connection = DB::connection();
        if (TestSandboxLease::acquire($connection)['key'] !== $identity) {
            throw new LogicException('Refusing fixture cleanup after the connected physical sandbox changed.');
        }
        if ($profile !== config('crm.schema_profile') || CommittedTestSchemaState::needsRebuild($identity, $profile, RefreshDatabaseState::$migrated)) {
            // A DDL/down test deliberately changed the schema. Do not execute a
            // stale table list; the next fixture performs a guarded fresh build.
            TestSchemaLifecycle::invalidate($identity);

            return;
        }
        TestSchemaLifecycle::cleanFixtures($connection, function () use ($connection, $identity, $profile): void {
            foreach (CommittedTestSchemaState::tables($identity, $profile) as $table) {
                if (! in_array($table, ['migrations', 'calendar_locks'], true)) {
                    $connection->table($table)->delete();
                }
            }
        });
        if ((int) $connection->selectOne('SELECT @@foreign_key_checks AS value')->value !== 1
            || $connection->table('calendar_locks')->count() !== 1
            || (int) $connection->table('calendar_locks')->value('id') !== 1) {
            throw new LogicException('Fixture cleanup must restore foreign keys and preserve the calendar singleton.');
        }
    }
}
