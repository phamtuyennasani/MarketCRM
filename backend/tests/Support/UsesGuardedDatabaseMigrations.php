<?php

namespace Tests\Support;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

/** Per-test DDL fixtures retain their original fresh/rollback semantics. */
trait UsesGuardedDatabaseMigrations
{
    public function runDatabaseMigrations(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
        $identity = TestSandboxLease::acquire()['key'];
        TestSchemaLifecycle::runDdl($identity, function (): void {
            $this->beforeRefreshingDatabase();
            $this->artisan('migrate:fresh', $this->migrateFreshUsing())->assertSuccessful();
            $this->app[Kernel::class]->setArtisan(null);
            $this->afterRefreshingDatabase();
        });

        $this->beforeApplicationDestroyed(function () use ($identity): void {
            app(TestDatabaseGuard::class)->assertSafe();
            if (TestSandboxLease::acquire()['key'] !== $identity) {
                throw new \LogicException('Refusing rollback after the connected sandbox changed.');
            }
            TestSchemaLifecycle::runDdl($identity, function (): void {
                // Clear only this guarded sandbox's fixtures before migration
                // guards inspect durable history. Assertions have finished;
                // no application rollback policy is weakened for test cleanup.
                $connection = DB::connection();
                $tables = $connection->getSchemaBuilder()->getTableListing(schemaQualified: false);
                TestSchemaLifecycle::cleanFixtures($connection, function () use ($connection, $tables): void {
                    foreach ($tables as $table) {
                        if (! in_array($table, ['migrations', 'calendar_locks'], true)) {
                            $connection->table($table)->delete();
                        }
                    }
                });
                $this->artisan('migrate:rollback')->assertSuccessful();
            });
        });
    }
}
