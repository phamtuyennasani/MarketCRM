<?php

namespace Tests;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CommittedTestSchemaState;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;
use Throwable;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = parent::createApplication();
        // Mirror real Artisan events, which Laravel disables by default in PHPUnit.
        $app->make(Kernel::class)->rerouteSymfonyCommandEvents();

        return $app;
    }

    protected function setUpTraits()
    {
        app(TestDatabaseGuard::class)->assertSafe();
        $identity = TestSandboxLease::acquire()['key'];
        if (CommittedTestSchemaState::needsRebuild($identity, (string) config('crm.schema_profile'), RefreshDatabaseState::$migrated)) {
            RefreshDatabaseState::$migrated = false;
        }
        try {
            return parent::setUpTraits();
        } catch (Throwable $error) {
            TestSchemaLifecycle::invalidate($identity);
            throw $error;
        }
    }

    protected function migrateDatabases(): void
    {
        $identity = TestSandboxLease::acquire()['key'];
        TestSchemaLifecycle::invalidate($identity);
        try {
            $this->artisan('migrate:fresh', $this->migrateFreshUsing())->assertSuccessful();
            $connection = DB::connection();
            TestSandboxLease::verifyOwned($connection);
            CommittedTestSchemaState::markReady($identity, (string) config('crm.schema_profile'),
                $connection->getSchemaBuilder()->getTableListing(schemaQualified: false), CommittedTestSchemaState::generation($identity));
        } catch (Throwable $error) {
            TestSchemaLifecycle::invalidate($identity);
            throw $error;
        }
    }
}
