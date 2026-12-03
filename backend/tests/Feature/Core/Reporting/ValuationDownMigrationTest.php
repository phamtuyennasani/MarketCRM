<?php

namespace Tests\Feature\Core\Reporting;

use App\Support\Database\TestDatabaseGuard;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InvalidatesTestSchema;
use Tests\Support\UsesGuardedDatabaseMigrations;

class ValuationDownMigrationTest extends TestCase
{
    use DatabaseMigrations, UsesGuardedDatabaseMigrations {
        UsesGuardedDatabaseMigrations::runDatabaseMigrations insteadof DatabaseMigrations;
    }
    use InvalidatesTestSchema;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    public function test_empty_valuation_schema_can_downgrade_and_forward_without_losing_existing_stock_tables(): void
    {
        $migration = require database_path('migrations/core/2026_12_02_200000_create_lot_valuation_tables.php');
        $migration->down();
        foreach (['lot_valuation_requests', 'lot_valuation_runs', 'lot_valuation_rows'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertFalse(Schema::hasColumn('lots', 'current_valuation_run_id'));
        $this->assertTrue(Schema::hasTable('stock_movements'));
        $this->assertTrue(Schema::hasTable('lot_cost_versions'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('lots', 'current_valuation_run_id'));
        $constraints = DB::select("SELECT CONSTRAINT_NAME,ENFORCED FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME IN ('lot_valuation_requests','lot_valuation_runs','lot_valuation_rows') AND CONSTRAINT_TYPE='CHECK'");
        $this->assertCount(3, $constraints);
        foreach ($constraints as $constraint) {
            $this->assertSame('YES', $constraint->ENFORCED);
        }
    }
}
