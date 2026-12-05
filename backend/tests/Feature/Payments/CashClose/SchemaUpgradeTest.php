<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TestSchemaLifecycle;

/** M10 physical fixtures test additive upgrade, not public B17 workflow acceptance. */
final class SchemaUpgradeTest extends CashCloseSchemaTestCase
{
    /**
     * @return array{columns:array<string,list<string>>,hashes:array<string,string>,migrations:array<mixed>} */
    private function populatedM10Checkpoint(): array
    {
        $this->assertDdlOwner();
        TestSchemaLifecycle::invalidate();
        (require $this->m11Path())->down();
        DB::table('migrations')->where('migration', self::M11)->delete();
        $this->refundGraph();
        $this->approvedReturn();
        $columns = [];
        foreach (TestSchemaLifecycle::tableListing(DB::connection()) as $table) {
            $columns[$table] = Schema::getColumnListing($table);
        }

        return ['columns' => $columns, 'hashes' => $this->columnHashes($columns),
            'migrations' => DB::table('migrations')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()];
    }

    /**
     * @param array<string,list<string>> $columns
     * @return array<string,string> */
    private function columnHashes(array $columns): array
    {
        $result = [];
        foreach ($columns as $table => $names) {
            if ($table === 'migrations') {
                continue;
            }
            $rows = DB::table($table)->select($names)->get()->map(fn ($row) => serialize((array) $row))->all();
            sort($rows, SORT_STRING);
            $result[$table] = hash('sha256', serialize($rows));
        }
        ksort($result, SORT_STRING);

        return $result;
    }

    public function test_populated_m10_upgrade_preserves_all_old_columns_and_never_backfills_cash_decisions(): void
    {
        $before = $this->populatedM10Checkpoint();
        $this->assertSame(0, Artisan::call('migrate', ['--path' => [$this->m11Path()], '--realpath' => true, '--force' => true]));
        $this->assertSame($before['hashes'], $this->columnHashes($before['columns']));
        $this->assertSame($before['migrations'], DB::table('migrations')->where('migration', '<>', self::M11)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        foreach (['cash_counts', 'cash_handovers', 'cash_handover_lines', 'cash_handover_receipts', 'cash_handover_resolutions', 'cash_fund_movements'] as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
        $this->assertSame(0, DB::table('cash_sources')->whereNotNull('handover_receipt_id')->count());
        $this->assertSame(0, DB::table('cash_events')->whereNotNull('cash_fund_movement_id')->count());
    }

    public function test_empty_m11_down_restores_old_checks_and_preserves_existing_money_history(): void
    {
        $before = $this->populatedM10Checkpoint();
        $this->assertSame(0, Artisan::call('migrate', ['--path' => [$this->m11Path()], '--realpath' => true, '--force' => true]));
        $this->assertDdlOwner();
        TestSchemaLifecycle::invalidate();
        (require $this->m11Path())->down();
        $this->assertSame($before['hashes'], $this->columnHashes($before['columns']));
        $this->assertFalse(Schema::hasColumn('cash_sources', 'handover_receipt_id'));
        $this->assertFalse(Schema::hasColumn('cash_events', 'cash_fund_movement_id'));
        $this->assertFalse(Schema::hasTable('cash_counts'));
        $checks = DB::select("SELECT CONSTRAINT_NAME AS name FROM information_schema.check_constraints WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ('cash_sources_values_check','cash_events_values_check')");
        $this->assertCount(2, $checks);
        DB::table('migrations')->where('migration', self::M11)->delete();
    }

    public function test_legacy_closed_cash_session_is_not_given_a_fabricated_count_or_receipt_on_upgrade(): void
    {
        $this->assertDdlOwner();
        TestSchemaLifecycle::invalidate();
        (require $this->m11Path())->down();
        DB::table('migrations')->where('migration', self::M11)->delete();
        DB::table('cash_sessions')->where('id', $this->schemaSession['id'])->update(['state' => 'CLOSED',
            'closed_by' => $this->actor->id, 'closed_at' => $this->stamp]);
        $before = (array) DB::table('cash_sessions')->where('id', $this->schemaSession['id'])->firstOrFail();
        $this->assertSame(0, Artisan::call('migrate', ['--path' => [$this->m11Path()], '--realpath' => true, '--force' => true]));
        $this->assertSame($before, (array) DB::table('cash_sessions')->where('id', $this->schemaSession['id'])->firstOrFail());
        $this->assertSame(0, DB::table('cash_counts')->count());
        $this->assertSame(0, DB::table('cash_handover_receipts')->count());
    }

    public function test_partial_first_create_failure_is_visible_and_is_not_mislabelled_as_backup_restore(): void
    {
        $this->assertDdlOwner();
        TestSchemaLifecycle::invalidate();
        (require $this->m11Path())->down();
        DB::table('migrations')->where('migration', self::M11)->delete();
        $failed = false;
        DB::connection()->beforeExecuting(function (string $query) use (&$failed): void {
            if (! $failed && preg_match('/^create table [`"]?cash_handovers/i', $query)) {
                $failed = true;
                throw new \RuntimeException('M11 controlled second-CREATE fault');
            }
        });
        try {
            (require $this->m11Path())->up();
            $this->fail('Injected DDL fault not observed.');
        } catch (\RuntimeException $error) {
            $this->assertSame('M11 controlled second-CREATE fault', $error->getMessage());
        }
        $this->assertTrue($failed);
        $this->assertTrue(Schema::hasTable('cash_counts'));
        $this->assertFalse(Schema::hasTable('cash_handovers'));
        $this->assertFalse(Schema::hasTable('cash_fund_movements'));
        $this->assertSame(0, DB::table('migrations')->where('migration', self::M11)->count());
        // Guarded test-harness cleanup is not the separate actual dump/import recovery drill.
    }
}
