<?php

namespace Tests;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    private static ?string $schemaIdentity = null;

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
        $identity = config('database.connections.mysql.database').':'.config('crm.schema_profile');
        if (self::$schemaIdentity !== $identity) {
            RefreshDatabaseState::$migrated = false;
            self::$schemaIdentity = $identity;
        }

        return parent::setUpTraits();
    }
}
