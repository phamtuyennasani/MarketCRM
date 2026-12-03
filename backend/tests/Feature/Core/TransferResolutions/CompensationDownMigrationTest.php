<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Models\StockEvent;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\InvalidatesTestSchema;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;

class CompensationDownMigrationTest extends TestCase
{
    use CompensationSchemaFixtures;
    use InvalidatesTestSchema;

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

    public function test_empty_compensation_schema_can_roll_back_and_migrate_forward_preserving_returns(): void
    {
        $migration = require database_path('migrations/core/2026_12_02_190000_create_transfer_compensation_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('transfer_compensations'));
        $this->assertTrue(Schema::hasTable('transfer_return_receipts'));
        $this->assertTrue(Schema::hasTable('inventory_adjustment_lines'));
        $indexes = DB::select("SHOW INDEX FROM inventory_adjustment_lines WHERE Key_name = 'adjustment_lines_compensation_scope_unique'");
        $this->assertSame([], $indexes);
        $migration->up();
        $this->assertTrue(Schema::hasTable('transfer_compensation_postings'));
        $this->assertNotEmpty(DB::select("SHOW INDEX FROM inventory_adjustment_lines WHERE Key_name = 'adjustment_lines_compensation_scope_unique'"));
    }

    public function test_waiting_compensation_history_refuses_down_before_any_ddl_or_deletion(): void
    {
        $case = $this->compensation()->fresh();
        $confirmation = $this->compensationConfirmation($case)->fresh();
        $before = $case->getRawOriginal();
        $confirmationBefore = $confirmation->getRawOriginal();
        $this->assertCompensationDownRefused();
        $this->assertSame($before, $case->fresh()->getRawOriginal());
        $this->assertSame($confirmationBefore, $confirmation->fresh()->getRawOriginal());
    }

    public function test_typed_ledger_history_alone_also_refuses_down_before_ddl(): void
    {
        $event = StockEvent::factory()->create(['type' => 'COUNT_COMPENSATION', 'source_document_type' => 'TRANSFER_COMPENSATION_POSTING']);
        $before = $event->fresh()->getRawOriginal();
        $this->assertCompensationDownRefused();
        $this->assertSame($before, $event->fresh()->getRawOriginal());
    }

    private function assertCompensationDownRefused(): void
    {
        $migration = require database_path('migrations/core/2026_12_02_190000_create_transfer_compensation_tables.php');
        try {
            $migration->down();
            $this->fail('Rollback cannot erase compensation history.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('rollback refused', $error->getMessage());
        }
        $this->assertTrue(Schema::hasTable('transfer_compensations'));
        $this->assertTrue(Schema::hasTable('transfer_compensation_confirmations'));
        $this->assertTrue(Schema::hasTable('transfer_compensation_postings'));
        $this->assertNotEmpty(DB::select("SHOW INDEX FROM inventory_adjustment_lines WHERE Key_name = 'adjustment_lines_compensation_scope_unique'"));
    }
}
