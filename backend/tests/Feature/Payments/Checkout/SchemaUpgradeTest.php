<?php

namespace Tests\Feature\Payments\Checkout;

use App\Models\Sale;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;
use Tests\Support\UsesCommittedTransferDatabase;

class SchemaUpgradeTest extends TestCase
{
    use CheckoutSchemaFixtures, DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private const M08 = '2026_12_03_000000_create_payments_foundation_tables';

    private const M09 = '2026_12_03_010000_create_checkout_payment_tables';

    /** Physical B13 checkpoint, using full bootstrap metadata without pretending M09 is installed. */
    private function m08Checkpoint(): array
    {
        app(TestDatabaseGuard::class)->assertSafe();
        TestSandboxLease::acquire();
        TestSchemaLifecycle::assertOutsideTransaction(DB::connection());
        TestSchemaLifecycle::invalidate();
        $this->artisan('migrate:fresh', ['--path' => [database_path('migrations/core'), database_path('migrations/payments/'.self::M08.'.php')],
            '--realpath' => true, '--force' => true])->assertSuccessful();
        // Current core includes the three additive 04/12 migrations; only M08
        // is installed from payments at this physical checkpoint.
        $this->assertSame(27, DB::table('migrations')->count());
        $this->assertFalse(Schema::hasTable('payment_receipts'));
        $this->checkoutSchemaFixture();
        // A legacy STOCK_ONLY sale intentionally lacks settlement; M09 must not infer payment/debt.
        $legacy = Sale::factory()->create(['customer_id' => $this->customer->id, 'sale_kind' => 'WHOLESALE']);
        $tables = TestSchemaLifecycle::tableListing(DB::connection());
        $columns = [];
        foreach ($tables as $table) {
            $columns[$table] = DB::getSchemaBuilder()->getColumnListing($table);
        }

        return ['checkpoint' => 'B13_M08', 'legacy_sale_id' => $legacy->id, 'columns' => $columns,
            'migration_rows' => DB::table('migrations')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()];
    }

    /** @param array<string,list<string>> $columns */
    private function oldColumnHashes(array $columns): array
    {
        $hashes = [];
        foreach ($columns as $table => $names) {
            if ($table === 'migrations') {
                continue;
            }
            $rows = DB::table($table)->select($names)->get()->map(fn ($row) => serialize((array) $row))->all();
            sort($rows, SORT_STRING);
            $hashes[$table] = hash('sha256', serialize($rows));
        }
        ksort($hashes, SORT_STRING);

        return $hashes;
    }

    public function test_m08_money_and_core_history_survive_m09_without_synthetic_receipts_debt_or_backfill(): void
    {
        $baseline = $this->m08Checkpoint();
        $before = $this->oldColumnHashes($baseline['columns']);
        app(TestDatabaseGuard::class)->assertSafe();
        TestSandboxLease::verifyOwned(DB::connection());
        $this->artisan('migrate', ['--path' => [database_path('migrations/payments/'.self::M09.'.php')], '--realpath' => true, '--force' => true])->assertSuccessful();
        $this->assertSame($before, $this->oldColumnHashes($baseline['columns']));
        $this->assertSame($baseline['migration_rows'], DB::table('migrations')->where('migration', '<>', self::M09)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertSame(28, DB::table('migrations')->count());
        foreach (['payment_receipts', 'receipt_components', 'sale_settlement_snapshots'] as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
        $this->assertSame('STOCK_ONLY', Sale::findOrFail($baseline['legacy_sale_id'])->shift->operating_mode);
        $this->assertSame('1000000', DB::table('customer_site_accounts')->where('id', $this->schemaAccount)->value('balance'));
        $this->assertSame(0, DB::table('receivable_entries')->whereIn('entry_type', ['SALE_CREDIT', 'DEBT_COLLECTION'])->count());
        $this->assertSame(0, DB::table('cash_events')->where('event_type', 'CUSTOMER_RECEIPT')->count());
        $this->assertSame(0, DB::table('cash_events')->whereNotNull('payment_receipt_id')->count());
        $this->assertSame(0, DB::table('receivable_entries')->whereNotNull('sale_settlement_snapshot_id')->orWhereNotNull('payment_receipt_id')->count());
    }

    public function test_partial_m09_ddl_keeps_old_rows_and_does_not_record_or_blindly_retry_the_migration(): void
    {
        $baseline = $this->m08Checkpoint();
        $before = $this->oldColumnHashes($baseline['columns']);
        $armed = true;
        DB::listen(function (QueryExecuted $query) use (&$armed): void {
            if ($armed && preg_match('/^create table `payment_receipts`/i', $query->sql)) {
                $armed = false;
                throw new \RuntimeException('M09_INJECTED_AFTER_COMMITTED_CREATE');
            }
        });
        $migration = require database_path('migrations/payments/'.self::M09.'.php');
        app(TestDatabaseGuard::class)->assertSafe();
        TestSandboxLease::verifyOwned(DB::connection());
        try {
            $migration->up();
            $this->fail('The controlled MySQL DDL fault must interrupt up.');
        } catch (\RuntimeException $error) {
            $this->assertSame('M09_INJECTED_AFTER_COMMITTED_CREATE', $error->getMessage());
        }
        $this->assertTrue(Schema::hasTable('payment_receipts'));
        $this->assertFalse(Schema::hasTable('receipt_components'));
        $this->assertFalse(DB::table('migrations')->where('migration', self::M09)->exists());
        $this->assertSame($before, $this->oldColumnHashes($baseline['columns']));
        $partial = TestSchemaLifecycle::tableListing(DB::connection());
        app(TestDatabaseGuard::class)->assertSafe();
        TestSandboxLease::verifyOwned(DB::connection());
        try {
            $migration->up();
            $this->fail('Existing partial objects must not be silently accepted.');
        } catch (QueryException $error) {
            $this->assertSame(1061, (int) $error->errorInfo[1]);
        }
        $this->assertSame($partial, TestSchemaLifecycle::tableListing(DB::connection()));
        $this->assertSame($baseline['migration_rows'], DB::table('migrations')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        TestSchemaLifecycle::invalidate();
        // Subsequent test cleanup is not a claimed reviewed-backup recovery.
    }
}
