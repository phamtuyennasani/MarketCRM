<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\CashCloseSchemaCheckpoint;
use Tests\Support\FinancialReportSchemaCheckpoint;

final class SchemaUpgradeTest extends SchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_upgrade_and_down_keep_all_b11_bytes_columns_and_original_migration_rows(): void
    {
        $original = FinancialReportSchemaCheckpoint::remove();
        try {
            foreach (self::LEGACY as $kind) {
                $this->artifact($kind);
            }
            $rows = $this->artifactRows();
            $columns = Schema::getColumnListing('report_exports');
            $repository = $this->repository();
            $checks = $this->checks();
            $this->reject(fn () => $this->artifact('pay_cash'), 3819);
            $this->ddl(fn () => $this->assertSame(0, Artisan::call('migrate', ['--path' => [database_path('migrations/payments/'.self::M12.'.php')], '--realpath' => true, '--force' => true])));
            $this->assertSame($rows, $this->artifactRows());
            $this->assertSame($columns, Schema::getColumnListing('report_exports'));
            $this->assertSame($repository, array_values(array_filter($this->repository(), fn (array $row): bool => $row['migration'] !== self::M12)));
            $this->assertSame($checks['report_exports_file_check'], $this->checks()['report_exports_file_check']);
            $this->assertStringContainsString('pay_cash', $this->checks()['report_exports_values_check']);
            $this->assertNotNull(FinancialReportSchemaCheckpoint::remove());
            $this->assertSame($rows, $this->artifactRows());
            $this->assertSame($repository, $this->repository());
            $this->assertSame($checks, $this->checks());
            $this->reject(fn () => $this->artifact('pay_cash'), 3819);
        } finally {
            FinancialReportSchemaCheckpoint::remove();
            FinancialReportSchemaCheckpoint::restore($original);
        }
        // Restore the complete current stack, including the additive core and
        // DEBT_FIRST migrations, while retaining the original M12 record below.
        $this->assertSame(33, DB::table('migrations')->count());
        $this->assertSame($original, DB::table('migrations')->where('migration', self::M12)->get()->map(fn ($row): array => (array) $row)->all());
    }

    /** @return array<string,array{string}> */
    public static function financialKinds(): array
    {
        $cases = [];
        foreach (self::FINANCIAL as $kind) {
            $cases[$kind] = [$kind];
        }

        return $cases;
    }

    #[DataProvider('financialKinds')]
    public function test_financial_artifacts_block_down_before_first_ddl_without_changing_any_bytes(string $kind): void
    {
        $this->artifact('stock');
        $this->artifact($kind);
        $rows = $this->artifactRows();
        $repository = $this->repository();
        $checks = $this->checks();
        $ddl = [];
        DB::listen(function (QueryExecuted $event) use (&$ddl): void {
            if (preg_match('/\A\s*(ALTER|DROP|CREATE)\b/i', $event->sql)) {
                $ddl[] = $event->sql;
            }
        });
        try {
            $this->ddl(fn () => $this->migrateDown());
            $this->fail('Expected M12 history guard.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('M12 rollback refused', $error->getMessage());
        }
        $this->assertSame([], $ddl);
        $this->assertSame($rows, $this->artifactRows());
        $this->assertSame($repository, $this->repository());
        $this->assertSame($checks, $this->checks());
    }

    public function test_empty_m11_can_down_and_up_without_touching_independent_m12_or_its_artifacts(): void
    {
        $this->artifact('pay_cash');
        $repository = $this->repository();
        $rows = $this->artifactRows();
        $checks = $this->checks();
        $records = CashCloseSchemaCheckpoint::removeEmpty();
        try {
            $this->assertFalse(Schema::hasTable('cash_counts'));
            $this->assertTrue(DB::table('migrations')->where('migration', self::M12)->exists());
            $this->assertSame($rows, $this->artifactRows());
            $this->assertSame($checks, $this->checks());
        } finally {
            CashCloseSchemaCheckpoint::restore($records);
        }
        $this->assertSame($repository, $this->repository());
        $this->assertSame($rows, $this->artifactRows());
        $this->assertSame($checks, $this->checks());
    }

    public function test_fault_after_native_check_change_is_visible_without_claiming_it_is_dump_recovery(): void
    {
        $records = FinancialReportSchemaCheckpoint::remove();
        $this->artifact('stock');
        $rows = $this->artifactRows();
        $fired = false;
        DB::listen(function (QueryExecuted $event) use (&$fired): void {
            if (! $fired && str_starts_with($event->sql, 'ALTER TABLE report_exports DROP CHECK report_exports_values_check')) {
                $fired = true;
                throw new RuntimeException('M12 controlled post-ALTER failure');
            }
        });
        try {
            try {
                $this->ddl(fn () => $this->migrateUp());
                $this->fail('Expected the post-DDL fault.');
            } catch (RuntimeException $error) {
                $this->assertSame('M12 controlled post-ALTER failure', $error->getMessage());
            }
            $this->assertTrue($fired);
            $this->assertStringContainsString('pay_cash', $this->checks()['report_exports_values_check']);
            $this->assertFalse(DB::table('migrations')->where('migration', self::M12)->exists());
            $this->assertSame($rows, $this->artifactRows());
        } finally {
            // Restore this test's exact original checkpoint; this is not a backup restore.
            $this->ddl(fn () => $this->migrateDown());
            FinancialReportSchemaCheckpoint::restore($records);
        }
    }
}
