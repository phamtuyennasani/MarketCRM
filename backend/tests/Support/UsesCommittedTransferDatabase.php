<?php

namespace Tests\Support;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Foundation\Testing\RefreshDatabaseState;

/** For committed fixtures whose production down migration must preserve history. */
trait UsesCommittedTransferDatabase
{
    public function runDatabaseMigrations(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
        $this->beforeRefreshingDatabase();
        $this->refreshTestDatabase();
        $this->afterRefreshingDatabase();

        $this->beforeApplicationDestroyed(function (): void {
            app(TestDatabaseGuard::class)->assertSafe();
            // This is a dedicated test database reset, never a production down
            // migration or an attempt to bypass its business-history guard.
            $this->artisan('migrate:fresh', $this->migrateFreshUsing())->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
        });
    }
}
