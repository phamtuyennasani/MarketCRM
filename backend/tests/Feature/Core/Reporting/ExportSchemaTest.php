<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\ReportExport;
use App\Support\Clock\Clock;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\FinancialReportSchemaCheckpoint;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;

class ExportSchemaTest extends ValuationTestCase
{
    /** @return array<string, array{array<string, mixed>}> */
    public static function invalidArtifacts(): array
    {
        return [
            'unknown kind' => [['kind' => 'payments']], 'unfinished' => [['status' => 'PENDING']],
            'mutable revision' => [['version' => 2]], 'zero bytes' => [['size' => 0]], 'wrong bytes' => [['size' => 100]],
            'empty scope' => [['scope_site_ids' => []]], 'filters must be object' => [['filters' => []]],
            'source manifest must be object' => [['source_manifest' => []]], 'result must be object' => [['result_snapshot' => []]],
            'invalid hash' => [['sha256' => 'not-a-hash']], 'public disk' => [['disk' => 'public']],
            'untrusted path' => [['storage_path' => '../secret.csv']], 'HTML artifact' => [['mime_type' => 'text/html']],
        ];
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('invalidArtifacts')]
    public function test_database_rejects_invalid_artifact_metadata(array $changes): void
    {
        try {
            ReportExport::query()->create([...$this->valid(), ...$changes]);
            $this->fail('Expected CHECK violation.');
        } catch (QueryException $e) {
            $this->assertSame(3819, $e->errorInfo[1]);
        }
        $this->assertDatabaseCount('report_exports', 0);
    }

    public function test_export_cannot_reference_a_missing_creator_or_site(): void
    {
        foreach (['created_by', 'site_id'] as $field) {
            try {
                ReportExport::query()->create([...$this->valid(), $field => (string) Str::uuid()]);
                $this->fail('Expected foreign key violation.');
            } catch (QueryException $e) {
                $this->assertSame(1452, $e->errorInfo[1]);
            }
        }
        $this->assertDatabaseCount('report_exports', 0);
    }

    public function test_populated_rollback_refuses_before_removing_any_export(): void
    {
        $record = ReportExport::query()->create($this->valid());
        $migration = require database_path('migrations/core/2026_12_02_210000_create_report_exports_table.php');
        try {
            TestSchemaLifecycle::runDdl(TestSandboxLease::acquire()['key'], static function () use ($migration): void {
                $migration->down();
            });
            $this->fail('Expected immutable export rollback refusal.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('rollback refused', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('report_exports'));
        $this->assertSame('abc', $record->fresh()->csv_content);
    }

    public function test_empty_down_and_forward_restore_the_export_schema(): void
    {
        $migration = require database_path('migrations/core/2026_12_02_210000_create_report_exports_table.php');
        $financialRecords = FinancialReportSchemaCheckpoint::remove();
        try {
            TestSchemaLifecycle::runDdl(TestSandboxLease::acquire()['key'], static function () use ($migration): void {
                $migration->down();
            });
            $this->assertFalse(Schema::hasTable('report_exports'));
        } finally {
            if (! Schema::hasTable('report_exports')) {
                TestSchemaLifecycle::runDdl(TestSandboxLease::acquire()['key'], static function () use ($migration): void {
                    $migration->up();
                });
            }
            FinancialReportSchemaCheckpoint::restore($financialRecords);
        }
        $this->assertTrue(Schema::hasColumns('report_exports', ['csv_content', 'source_manifest', 'result_snapshot']));
        $this->assertSame('abc', ReportExport::query()->create($this->valid())->csv_content);
    }

    /** @return array<string, mixed> */
    private function valid(): array
    {
        $id = (string) Str::uuid();

        return ['id' => $id, 'created_by' => $this->actor->id, 'site_id' => $this->site->id, 'kind' => 'stock', 'status' => 'READY', 'version' => 1,
            'costs_included' => false, 'scope_site_ids' => [$this->site->id], 'permission_requirements' => ['reports.view', 'stock.view'],
            'filters' => ['site_ids' => [$this->site->id]], 'cost_versions' => [], 'source_manifest' => ['schema' => 1], 'result_snapshot' => ['schema' => 1],
            'as_of' => app(Clock::class)->now(), 'cost_as_of' => app(Clock::class)->now(), 'data_as_of' => app(Clock::class)->now(),
            'disk' => 'local', 'storage_path' => 'reports/'.$id.'.csv', 'filename' => 'marketcrm-stock-'.$id.'.csv',
            'mime_type' => 'text/csv; charset=UTF-8', 'size' => 3, 'sha256' => hash('sha256', 'abc'), 'csv_content' => 'abc'];
    }
}
