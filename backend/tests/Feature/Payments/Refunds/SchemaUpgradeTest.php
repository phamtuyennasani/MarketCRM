<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CashCloseSchemaCheckpoint;
use Tests\Support\DebtFirstSchemaCheckpoint;
use Tests\Support\TestSchemaLifecycle;

final class SchemaUpgradeTest extends RefundSchemaTestCase
{
    /** @var list<array<string,mixed>>|null */
    private ?array $cashCloseRecords = null;

    /** @var array{column_present:bool,checks:array<string,string>,migrations:list<array<string,mixed>>}|null */
    private ?array $debtFirstState = null;

    /** @var array{id:mixed,migration:mixed,batch:mixed}|null */
    private ?array $originalM10Record = null;

    /**
     * @return array{columns:array<string,list<string>>,hashes:array<string,string>,graph:array<string,string>,manifest:string,migrations:array<mixed>} */
    private function populatedB15Checkpoint(): array
    {
        $this->assertDdlOwner();
        TestSchemaLifecycle::invalidate();
        $record = DB::table('migrations')->where('migration', self::M10)->firstOrFail();
        $this->originalM10Record = ['id' => $record->id, 'migration' => $record->migration, 'batch' => $record->batch];
        $this->debtFirstState = DebtFirstSchemaCheckpoint::removeEmpty();
        $this->assertNotNull($this->debtFirstState);
        $this->assertTrue($this->debtFirstState['column_present']);
        $this->assertCount(5, $this->debtFirstState['checks']);
        $this->cashCloseRecords = CashCloseSchemaCheckpoint::removeEmpty();
        (require $this->m10Path())->down();
        DB::table('migrations')->where('migration', self::M10)->delete();
        $graph = $this->refundGraph();
        $columns = [];
        foreach (TestSchemaLifecycle::tableListing(DB::connection()) as $table) {
            $columns[$table] = Schema::getColumnListing($table);
        }

        return ['columns' => $columns, 'hashes' => $this->columnHashes($columns), 'graph' => $graph,
            'manifest' => DB::table('settlement_corrections')->where('id', $graph['correction'])->value('after_manifest'),
            'migrations' => DB::table('migrations')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()];
    }

    /** @param array<string,list<string>> $columns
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

    public function test_populated_b15_upgrade_backfills_only_typed_correction_identity_without_rewriting_historical_manifest(): void
    {
        $before = $this->populatedB15Checkpoint();
        $this->assertSame(0, Artisan::call('migrate', ['--path' => [$this->m10Path()], '--realpath' => true, '--force' => true]));
        $this->assertSame($before['hashes'], $this->columnHashes($before['columns']));
        $this->assertSame($before['migrations'], DB::table('migrations')->where('migration', '<>', self::M10)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        $row = DB::table('refund_obligations')->where('id', $before['graph']['obligation'])->firstOrFail();
        $this->assertSame($row->source_id, $row->settlement_correction_id);
        $this->assertNull($row->return_financial_resolution_id);
        $this->assertSame('0', $row->paid_amount);
        $this->assertSame('0', $row->reserved_amount);
        $this->assertSame(1, (int) $row->version);
        $this->assertSame($before['manifest'], DB::table('settlement_corrections')->where('id', $before['graph']['correction'])->value('after_manifest'));
        foreach (['return_financial_resolutions', 'refund_payout_intents', 'refund_payouts'] as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
        $this->restoreCurrentStack();
    }

    public function test_empty_m10_down_preserves_existing_b15_obligation_and_restores_original_nullability_and_checks(): void
    {
        $before = $this->populatedB15Checkpoint();
        $this->assertSame(0, Artisan::call('migrate', ['--path' => [$this->m10Path()], '--realpath' => true, '--force' => true]));
        $this->assertDdlOwner();
        TestSchemaLifecycle::invalidate();
        (require $this->m10Path())->down();
        $this->assertSame($before['hashes'], $this->columnHashes($before['columns']));
        $this->assertFalse(Schema::hasColumn('refund_obligations', 'settlement_correction_id'));
        foreach (['receipt_kind', 'correction_refund_source_id'] as $name) {
            $column = DB::selectOne('SELECT IS_NULLABLE AS nullable FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', ['refund_obligations', $name]);
            $this->assertSame('NO', $column->nullable);
        }
        $this->reject(fn () => DB::table('refund_obligations')->where('id', $before['graph']['obligation'])->update(['version' => 2]), 3819);
        DB::table('migrations')->where('migration', self::M10)->delete();
        $this->assertSame(0, Artisan::call('migrate', ['--path' => [$this->m10Path()], '--realpath' => true, '--force' => true]));
        $this->restoreCurrentStack();
    }

    private function restoreCurrentStack(): void
    {
        $this->assertNotNull($this->originalM10Record);
        // The explicit upgrade inserted a fresh M10 repository row. Restore its
        // original identity/batch before restoring the later M11 dependency.
        DB::table('migrations')->where('migration', self::M10)->update($this->originalM10Record);
        $this->assertSame($this->originalM10Record, (array) DB::table('migrations')->where('migration', self::M10)->firstOrFail());
        CashCloseSchemaCheckpoint::restore($this->cashCloseRecords);
        DebtFirstSchemaCheckpoint::restore($this->debtFirstState);
        $this->assertSame($this->debtFirstState, DebtFirstSchemaCheckpoint::currentState());
    }

    public function test_fault_before_second_create_is_observable_partial_ddl_and_never_claimed_as_restore_evidence(): void
    {
        $this->assertDdlOwner();
        TestSchemaLifecycle::invalidate();
        DebtFirstSchemaCheckpoint::removeEmpty();
        CashCloseSchemaCheckpoint::removeEmpty();
        (require $this->m10Path())->down();
        DB::table('migrations')->where('migration', self::M10)->delete();
        $failed = false;
        DB::connection()->beforeExecuting(function (string $query) use (&$failed): void {
            if (! $failed && preg_match('/^create table [`"]?refund_payout_intents/i', $query)) {
                $failed = true;
                throw new \RuntimeException('M10 controlled second-CREATE fault');
            }
        });
        try {
            (require $this->m10Path())->up();
            $this->fail('Injected fault was not observed.');
        } catch (\RuntimeException $error) {
            $this->assertSame('M10 controlled second-CREATE fault', $error->getMessage());
        }
        $this->assertTrue($failed);
        $this->assertTrue(Schema::hasTable('return_financial_resolutions'));
        $this->assertFalse(Schema::hasTable('refund_payout_intents'));
        $this->assertFalse(Schema::hasTable('refund_payouts'));
        $this->assertSame(0, DB::table('migrations')->where('migration', self::M10)->count());
        // Test harness performs guarded fresh cleanup. This is not backup-import recovery.
    }
}
