<?php

namespace Tests\Feature\Core\Transfers;

use App\Models\StockCountPhysicalLot;
use App\Models\StockMovement;
use App\Models\Transfer;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\InvalidatesTestSchema;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;

class DownMigrationTest extends TestCase
{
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
            // A guarded rollback must never delete business history. Fresh is
            // only this dedicated test database's cleanup, not migration down.
            $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
        } finally {
            TestSchemaLifecycle::invalidate();
            parent::tearDown();
        }
    }

    public function test_empty_m07_down_up_preserves_existing_site_ledger_and_reinstates_its_original_scope(): void
    {
        $this->assertSame(0, DB::transactionLevel());
        $movement = StockMovement::factory()->create();
        $before = $movement->getRawOriginal();
        // Roll later migrations back first, as Laravel does. M08 has foreign
        // keys into M07 even when its return/compensation history is empty.
        $compensations = require database_path('migrations/core/2026_12_02_190000_create_transfer_compensation_tables.php');
        $compensations->down();
        $returns = require database_path('migrations/core/2026_12_02_180000_create_transfer_return_tables.php');
        $returns->down();
        $migration = require database_path('migrations/core/2026_12_02_170000_create_transfer_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('transfers'));
        $this->assertFalse(Schema::hasTable('stock_count_physical_lots'));
        $this->assertFalse(Schema::hasColumn('stock_movements', 'location_type'));
        $this->assertFalse(Schema::hasColumn('shift_close_snapshots', 'physical_lots'));
        $legacy = (array) DB::table('stock_movements')->where('id', $movement->id)->first();
        unset($before['location_type'], $before['site_location_id']);
        $this->assertEquals($before, $legacy);
        $this->assertSame('NO', DB::selectOne("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_locations' AND COLUMN_NAME='site_id'")->IS_NULLABLE);
        $this->assertNotEmpty(DB::select("SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND CONSTRAINT_NAME='stock_movements_site_location_foreign'"));
        $migration->up();
        $this->assertTrue(Schema::hasTable('transfers'));
        $this->assertSame('SITE', DB::table('stock_movements')->where('id', $movement->id)->value('location_type'));
        $this->assertSame($legacy['location_id'], DB::table('stock_movements')->where('id', $movement->id)->value('site_location_id'));
        $this->assertSame('YES', DB::selectOne("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_locations' AND COLUMN_NAME='site_id'")->IS_NULLABLE);
        $returns->up();
        $compensations->up();
        $this->assertTrue(Schema::hasTable('transfer_resolutions'));
        $this->assertTrue(Schema::hasTable('transfer_return_receipts'));
    }

    public function test_down_refuses_existing_transfer_history_before_any_ddl_or_deletion(): void
    {
        $transfer = Transfer::factory()->dispatched()->create();
        $before = $transfer->getRawOriginal();
        $migration = require database_path('migrations/core/2026_12_02_170000_create_transfer_tables.php');
        try {
            $migration->down();
            $this->fail('M07 must refuse a rollback containing transfer history.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('rollback refused', $error->getMessage());
        }
        $this->assertEquals($before, $transfer->fresh()->getRawOriginal());
        $this->assertTrue(Schema::hasTable('transfer_receipts'));
        $this->assertTrue(Schema::hasColumn('stock_movements', 'location_type'));
        $this->assertTrue(Schema::hasColumn('shift_close_snapshots', 'physical_lots'));
    }

    public function test_down_refuses_frozen_physical_observations_instead_of_silently_erasing_count_evidence(): void
    {
        $physical = StockCountPhysicalLot::factory()->create();
        $before = $physical->getRawOriginal();
        $migration = require database_path('migrations/core/2026_12_02_170000_create_transfer_tables.php');
        try {
            $migration->down();
            $this->fail('M07 must preserve frozen observation history.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('rollback refused', $error->getMessage());
        }
        $this->assertEquals($before, $physical->fresh()->getRawOriginal());
        $this->assertTrue(Schema::hasTable('transfers'));
        $this->assertTrue(Schema::hasColumn('stock_movements', 'site_location_id'));
    }
}
