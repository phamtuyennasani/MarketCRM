<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\Sale;
use App\Support\Backup\DatabaseSnapshot;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TestSchemaLifecycle;

final class SchemaUpgradeTest extends CorrectionSchemaTestCase
{
    private const TABLES = ['settlement_correction_roots', 'settlement_corrections', 'settlement_correction_postings',
        'settlement_correction_segments', 'settlement_correction_account_effects', 'correction_refund_sources', 'refund_obligations'];

    /** @return array{columns:array<string,list<string>>,migrations:list<array<string,mixed>>,source:array<string,string>,snapshot:string,legacy:string} */
    private function m09Checkpoint(): array
    {
        $this->assertDdlOwner();
        TestSchemaLifecycle::invalidate();
        $this->artisan('migrate:fresh', ['--path' => [database_path('migrations/core'),
            database_path('migrations/payments/2026_12_03_000000_create_payments_foundation_tables.php'),
            database_path('migrations/payments/2026_12_03_010000_create_checkout_payment_tables.php')], '--realpath' => true, '--force' => true])->assertSuccessful();
        // Three additive 04/12 core migrations are part of this current-core
        // checkpoint; payment migrations after M09 remain excluded.
        $this->assertSame(28, DB::table('migrations')->count());
        $this->assertFalse(Schema::hasTable('settlement_correction_roots'));
        $this->correctionSource = null;
        $this->checkoutSchemaFixture();
        $source = $this->correctionSource(false);
        $snapshot = $this->checkoutSchemaSnapshot(['debt_before' => '600000', 'debt_after' => '1000000',
            'account_version_before' => 3, 'account_version_after' => 4, 'cash_session_version_before' => 2, 'cash_session_version_after' => 2]);
        $credit = $this->checkoutSchemaCreditEntry($snapshot, ['sequence' => 3, 'balance_before' => '600000', 'balance_after' => '1000000']);
        DB::table('sale_settlement_snapshots')->where('id', $snapshot)->update(['status' => 'POSTED', 'credit_entry_id' => $credit]);
        DB::table('customer_site_accounts')->where('id', $this->schemaAccount)->update(['balance' => '1000000', 'version' => 4, 'last_sequence' => 3]);
        $legacy = Sale::factory()->create(['customer_id' => $this->customer->id, 'sale_kind' => 'WHOLESALE']);
        $columns = [];
        foreach (TestSchemaLifecycle::tableListing(DB::connection()) as $table) {
            $columns[$table] = DB::getSchemaBuilder()->getColumnListing($table);
        }

        return ['columns' => $columns, 'migrations' => DB::table('migrations')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'source' => $source, 'snapshot' => $snapshot, 'legacy' => $legacy->id];
    }

    /** @param array<string,list<string>> $columns @return array<string,string> */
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

    public function test_populated_m09_upgrade_preserves_every_original_column_and_creates_no_synthetic_correction_or_refund(): void
    {
        $baseline = $this->m09Checkpoint();
        $before = $this->oldColumnHashes($baseline['columns']);
        $this->assertDdlOwner();
        $this->artisan('migrate', ['--path' => [database_path('migrations/payments/'.self::MIGRATION.'.php')], '--realpath' => true, '--force' => true])->assertSuccessful();
        $this->assertSame($before, $this->oldColumnHashes($baseline['columns']));
        $this->assertSame($baseline['migrations'], DB::table('migrations')->where('migration', '<>', self::MIGRATION)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertSame(29, DB::table('migrations')->count());
        foreach (self::TABLES as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
        foreach (['settlement_correction_id', 'settlement_correction_effect_id', 'correction_effect_no'] as $column) {
            $this->assertSame(0, DB::table('receivable_entries')->whereNotNull($column)->count());
        }
        $this->assertSame(1, DB::table('payment_receipts')->count());
        $this->assertSame('POSTED', DB::table('payment_receipts')->where('id', $baseline['source']['receipt'])->value('status'));
        $this->assertSame('400000', DB::table('sale_settlement_snapshots')->where('id', $baseline['snapshot'])->value('debt_added_at_checkout'));
        $this->assertFalse(DB::table('sale_settlement_snapshots')->where('sale_id', $baseline['legacy'])->exists());
        $this->assertSame('1000000', DB::table('customer_site_accounts')->where('id', $this->schemaAccount)->value('balance'));
        $this->assertSame('400000', DB::table('cash_sessions')->where('id', $this->schemaSession['id'])->value('posted_balance'));
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS enabled')->enabled);
        $integrity = (new DatabaseSnapshot)->integrity(DB::connection()->getPdo());
        $this->assertGreaterThan(320, $integrity['foreign_keys_checked']);
        $this->assertGreaterThan(163, $integrity['checks_checked']);
        $this->assertSame(0, $integrity['orphans']);
        $this->assertSame(0, $integrity['check_violations']);
        TestSchemaLifecycle::invalidate();
    }

    public function test_partial_b15_ddl_preserves_m09_history_and_cannot_be_recorded_or_blindly_retried(): void
    {
        $baseline = $this->m09Checkpoint();
        $before = $this->oldColumnHashes($baseline['columns']);
        $armed = true;
        DB::listen(function (QueryExecuted $query) use (&$armed): void {
            if ($armed && preg_match('/^create table `settlement_correction_roots`/i', $query->sql)) {
                $armed = false;
                throw new \RuntimeException('B15_INJECTED_AFTER_COMMITTED_CREATE');
            }
        });
        $migration = require database_path('migrations/payments/'.self::MIGRATION.'.php');
        $this->assertDdlOwner();
        try {
            $migration->up();
            $this->fail('The controlled native DDL fault must interrupt up.');
        } catch (\RuntimeException $error) {
            $this->assertSame('B15_INJECTED_AFTER_COMMITTED_CREATE', $error->getMessage());
        }
        $this->assertTrue(Schema::hasTable('settlement_correction_roots'));
        $this->assertFalse(Schema::hasTable('settlement_corrections'));
        $this->assertFalse(DB::table('migrations')->where('migration', self::MIGRATION)->exists());
        $this->assertSame($before, $this->oldColumnHashes($baseline['columns']));
        $partial = TestSchemaLifecycle::tableListing(DB::connection());
        $this->assertDdlOwner();
        try {
            $migration->up();
            $this->fail('A partial schema requires reviewed recovery, not blind retry.');
        } catch (QueryException $error) {
            $this->assertSame(1061, (int) $error->errorInfo[1]);
        }
        $this->assertSame($partial, TestSchemaLifecycle::tableListing(DB::connection()));
        $this->assertSame($before, $this->oldColumnHashes($baseline['columns']));
        $this->assertSame($baseline['migrations'], DB::table('migrations')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        TestSchemaLifecycle::invalidate();
        // Test teardown is guarded cleanup, not evidence of restoring an actual backup.
    }
}
