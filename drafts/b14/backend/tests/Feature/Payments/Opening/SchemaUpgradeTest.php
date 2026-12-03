<?php

namespace Tests\Feature\Payments\Opening;

use App\Models\Customer;
use App\Models\Sale;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;
use Tests\Support\UsesCommittedTransferDatabase;

class SchemaUpgradeTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private const MIGRATION = '2026_12_03_000000_create_payments_foundation_tables';

    private function coreBaseline(): array
    {
        $this->assertSame('full', config('crm.schema_profile'));
        app(TestDatabaseGuard::class)->assertSafe();
        TestSandboxLease::acquire();
        TestSchemaLifecycle::invalidate();
        // Explicit source checkpoint: full bootstrap, physically core22 only.
        // Future M09+ files do not change what the M08 upgrade test exercises.
        $this->artisan('migrate:fresh', ['--path' => [database_path('migrations/core')], '--realpath' => true, '--force' => true])->assertSuccessful();
        $this->assertSame(22, DB::table('migrations')->count());
        $this->assertFalse(Schema::hasTable('customer_site_accounts'));
        $this->assertFalse(DB::table('migrations')->where('migration', self::MIGRATION)->exists());
        $customer = Customer::factory()->create();
        $sale = Sale::factory()->wholesale()->create(['customer_id' => $customer->id]);
        $this->assertSame('STOCK_ONLY', $sale->shift->operating_mode);
        $tables = DB::connection()->getSchemaBuilder()->getTableListing(schemaQualified: false);

        return ['tables' => array_values(array_diff($tables, ['migrations'])), 'migrations' => DB::table('migrations')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'customer' => $customer->id, 'sale' => $sale->id];
    }

    private function migrateM08Checkpoint(): void
    {
        $this->artisan('migrate', [
            '--path' => [database_path('migrations/payments/'.self::MIGRATION.'.php')],
            '--realpath' => true, '--force' => true,
        ])->assertSuccessful();
        $this->assertSame(23, DB::table('migrations')->count());
    }

    private function hashes(array $tables): array
    {
        $result = [];
        foreach ($tables as $table) {
            $rows = DB::table($table)->get()->map(fn ($row) => serialize((array) $row))->all();
            sort($rows, SORT_STRING);
            $result[$table] = hash('sha256', serialize($rows));
        }
        ksort($result, SORT_STRING);

        return $result;
    }

    public function test_core_fixture_upgrades_to_full_without_creating_legacy_debt_money_or_rewriting_core_rows(): void
    {
        $baseline = $this->coreBaseline();
        $before = $this->hashes($baseline['tables']);
        $this->migrateM08Checkpoint();
        $this->assertSame($before, $this->hashes($baseline['tables']));
        $this->assertSame($baseline['migrations'], DB::table('migrations')->where('migration', '<>', self::MIGRATION)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertTrue(Schema::hasTable('cash_events'));
        foreach (['customer_site_accounts', 'opening_receivables', 'receivable_entries', 'cash_sources', 'cash_source_uses', 'cash_sessions', 'cash_events', 'site_payment_settings'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table.' must not receive synthetic upgrade rows.');
        }
        $this->assertFalse(Schema::hasTable('sale_settlement_snapshots'));
        $this->assertSame('STOCK_ONLY', Sale::query()->findOrFail($baseline['sale'])->shift->operating_mode);
        $this->migrateM08Checkpoint();
        $this->assertSame(1, DB::table('migrations')->where('migration', self::MIGRATION)->count());
        $this->assertSame($before, $this->hashes($baseline['tables']));
    }

    public function test_partial_ddl_does_not_record_migration_or_blindly_skip_mismatched_schema_on_retry(): void
    {
        $baseline = $this->coreBaseline();
        $before = $this->hashes($baseline['tables']);
        $armed = true;
        DB::listen(function (QueryExecuted $query) use (&$armed): void {
            if ($armed && preg_match('/^create table [`]?customer_site_accounts[`]?\s/i', $query->sql)) {
                $armed = false;
                throw new RuntimeException('M08_INJECTED_AFTER_COMMITTED_CREATE');
            }
        });
        $migration = require database_path('migrations/payments/'.self::MIGRATION.'.php');
        try {
            $migration->up();
            $this->fail('The deliberate DDL fault must interrupt migration.');
        } catch (RuntimeException $error) {
            $this->assertSame('M08_INJECTED_AFTER_COMMITTED_CREATE', $error->getMessage());
        }
        $this->assertTrue(Schema::hasTable('customer_site_accounts'), 'CREATE is not rolled back by MySQL.');
        $this->assertFalse(Schema::hasTable('cash_events'));
        $this->assertFalse(DB::table('migrations')->where('migration', self::MIGRATION)->exists());
        $this->assertSame($before, $this->hashes($baseline['tables']));
        $partialTables = DB::connection()->getSchemaBuilder()->getTableListing(schemaQualified: false);
        try {
            $migration->up();
            $this->fail('A partial migration must not silently accept existing mismatched objects.');
        } catch (QueryException $error) {
            $this->assertSame(1061, (int) $error->errorInfo[1]);
        }
        $this->assertSame($partialTables, DB::connection()->getSchemaBuilder()->getTableListing(schemaQualified: false));
        $this->assertSame($before, $this->hashes($baseline['tables']));
        $this->assertSame($baseline['migrations'], DB::table('migrations')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        // Fixture lifecycle invalidated above; its next guarded fresh is test cleanup,
        // not a claimed production recovery. Restore-reviewed-backup proof is separate.
    }
}
