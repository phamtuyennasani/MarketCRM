<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\InvalidatesTestSchema;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;

class DownMigrationTest extends TestCase
{
    use InvalidatesTestSchema;
    use ReturnSchemaFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        app(TestDatabaseGuard::class)->assertSafe();
        TestSandboxLease::acquire();
        TestSchemaLifecycle::invalidate();
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        try {
            app(TestDatabaseGuard::class)->assertSafe();
            TestSandboxLease::acquire();
            TestSchemaLifecycle::invalidate();
            $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
        } finally {
            TestSchemaLifecycle::invalidate();
            parent::tearDown();
        }
    }

    public function test_empty_return_schema_can_roll_back_and_migrate_forward_without_changing_m07(): void
    {
        $compensations = require database_path('migrations/core/2026_12_02_190000_create_transfer_compensation_tables.php');
        $compensations->down();
        $migration = require database_path('migrations/core/2026_12_02_180000_create_transfer_return_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('transfer_resolutions'));
        $this->assertTrue(Schema::hasTable('transfers'));
        $migration->up();
        $compensations->up();
        $this->assertTrue(Schema::hasTable('transfer_return_closures'));
    }

    public function test_return_history_refuses_down_before_any_ddl_or_data_deletion(): void
    {
        $resolution = $this->resolution();
        $before = $resolution->fresh()->getRawOriginal();
        $migration = require database_path('migrations/core/2026_12_02_180000_create_transfer_return_tables.php');
        try {
            $migration->down();
            $this->fail('A rollback cannot erase return-to-source history.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('rollback refused', $error->getMessage());
        }
        $this->assertSame($before, $resolution->fresh()->getRawOriginal());
        $this->assertTrue(Schema::hasTable('transfer_return_receipts'));
        $this->assertTrue(Schema::hasTable('transfer_return_closures'));
    }
}
