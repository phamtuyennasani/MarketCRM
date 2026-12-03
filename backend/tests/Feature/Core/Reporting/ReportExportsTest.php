<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\User;
use App\Modules\Reporting\Services\ReportExportService;
use App\Support\Commands\RequestResultLookup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\AuthenticatesApiDevice;

class ReportExportsTest extends ValuationTestCase
{
    use AuthenticatesApiDevice;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->stock(['2', '3']);
    }

    public function test_export_freezes_all_rows_filters_versions_manifest_and_csv_in_one_commit(): void
    {
        $this->postCost();
        $this->postCost('20000', 'price-second', 1);
        $this->product->update(['name' => '=HYPERLINK("https://example.test")']);
        $before = RequestResult::query()->count();
        $export = $this->makeExport('stock', ['per_page' => 1]);
        $record = ReportExport::query()->sole();
        $this->assertCount(2, $record->result_snapshot['rows']);
        $this->assertCount(2, $record->cost_versions);
        $this->assertNotEmpty($record->source_manifest['source_fingerprint']);
        $this->assertArrayNotHasKey('_source_manifest', $record->result_snapshot);
        $this->assertSame(strlen($record->csv_content), $export['size']);
        $this->assertSame(hash('sha256', $record->csv_content), $export['sha256']);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $record->csv_content);
        $this->assertStringContainsString("'=HYPERLINK", $record->csv_content);
        $this->assertStringNotContainsString('source_fingerprint', $record->csv_content);
        $this->assertStringNotContainsString('csv_content', json_encode($record, JSON_THROW_ON_ERROR));
        $this->assertSame($before + 1, RequestResult::query()->count());
        $this->assertSame(1, AuditLog::query()->where('operation', 'reports.export.create')->where('action', 'reports.export.create')->count());
    }

    public function test_replay_and_lookup_keep_the_original_snapshot_after_later_sales(): void
    {
        $service = app(ReportExportService::class);
        $input = ['site_ids' => [$this->site->id], 'include_costs' => true];
        $first = $service->create($this->actor, 'stock', 'export-stable', $input);
        $before = ReportExport::query()->sole()->getRawOriginal();
        $this->postSale($this->confirmed($this->input('1')), 'sale-after-export');
        $this->assertEquals($first, $service->create($this->actor, 'stock', 'export-stable', $input));
        $this->assertSame($before, ReportExport::query()->sole()->getRawOriginal());
        $lookup = app(RequestResultLookup::class)->handle($this->actor, ['operation' => 'reports.export.create', 'request_key' => 'export-stable', 'site_id' => $this->site->id]);
        $this->assertSame($first['export_id'], $lookup['export_id']);
        $this->assertSame($first['sha256'], $lookup['sha256']);
        $this->assertArrayNotHasKey('result_snapshot', $lookup);
        $this->assertArrayNotHasKey('storage_path', $lookup);
    }

    public function test_download_materializes_and_repairs_cache_from_the_durable_database_artifact(): void
    {
        $export = $this->makeExport();
        $service = app(ReportExportService::class);
        $file = $service->download($this->actor, $export['export_id']);
        $this->assertFileExists($file['path']);
        $this->assertSame($export['sha256'], hash_file('sha256', $file['path']));
        file_put_contents($file['path'], 'broken');
        $file = $service->download($this->actor, $export['export_id']);
        $this->assertSame($export['sha256'], hash_file('sha256', $file['path']));
        Storage::disk('local')->delete(ReportExport::query()->sole()->storage_path);
        $file = $service->download($this->actor, $export['export_id']);
        $this->assertSame($export['sha256'], hash_file('sha256', $file['path']));
    }

    public function test_export_has_owner_and_current_cost_permission_checks_even_when_private_file_exists(): void
    {
        $export = $this->makeExport();
        $service = app(ReportExportService::class);
        $service->download($this->actor, $export['export_id']);
        try {
            $service->download(User::factory()->create(), $export['export_id']);
            $this->fail('Other user cannot download an export.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
        $this->actor->roles()->firstOrFail()->permissions()->detach(Permission::query()->where('code', 'costs.view')->sole()->id);
        $this->expectException(AuthorizationException::class);
        $service->download($this->actor, $export['export_id']);
    }

    public function test_dashboard_export_rechecks_stock_permission_captured_in_its_artifact(): void
    {
        $export = $this->makeExport('dashboard');
        $record = ReportExport::query()->sole();
        $this->assertContains('stock.view', $record->permission_requirements);
        $this->actor->roles()->firstOrFail()->permissions()->detach(Permission::query()->where('code', 'stock.view')->sole()->id);
        $this->expectException(AuthorizationException::class);
        app(ReportExportService::class)->download($this->actor, $export['export_id']);
    }

    public function test_quantity_export_without_cost_rights_omits_costs_and_versions_from_csv_and_public_snapshot(): void
    {
        $this->postCost('12345.6789');
        $this->actor->roles()->firstOrFail()->permissions()->detach(Permission::query()->where('code', 'costs.view')->sole()->id);
        $this->makeExport();
        $record = ReportExport::query()->sole();
        $this->assertFalse($record->costs_included);
        $this->assertSame([], $record->cost_versions);
        $this->assertArrayNotHasKey('cost_versions', $record->result_snapshot);
        $this->assertArrayNotHasKey('costs', $record->result_snapshot['summary']);
        $this->assertStringNotContainsString('unit_cost', $record->csv_content);
        $this->assertStringNotContainsString('12345.6789', $record->csv_content);
    }

    public function test_corrupted_database_artifact_cannot_be_downloaded(): void
    {
        $export = $this->makeExport();
        $record = ReportExport::query()->sole();
        $content = $record->csv_content;
        $content[strlen($content) - 1] = 'x';
        DB::table('report_exports')->where('id', $record->id)->update(['csv_content' => $content]);
        $this->domain('REPORT_EXPORT_INTEGRITY_FAILED', fn () => app(ReportExportService::class)->download($this->actor, $export['export_id']));
    }

    public function test_fault_after_artifact_insert_rolls_back_snapshot_request_and_audit_together(): void
    {
        $before = RequestResult::query()->count();
        $fault = false;
        DB::listen(function ($query) use (&$fault): void {
            if (! $fault && str_starts_with(strtolower($query->sql), 'insert into `report_exports`')) {
                $fault = true;
                throw new RuntimeException('injected-artifact-fault');
            }
        });
        try {
            $this->makeExport();
            $this->fail('Expected insert fault');
        } catch (RuntimeException $e) {
            $this->assertSame('injected-artifact-fault', $e->getMessage());
        }
        $this->assertTrue($fault);
        $this->assertDatabaseCount('report_exports', 0);
        $this->assertSame($before, RequestResult::query()->count());
        $this->assertSame(0, AuditLog::query()->where('operation', 'reports.export.create')->count());
    }

    public function test_api_returns_curated_metadata_and_binary_download_with_current_authentication(): void
    {
        $this->authenticateApiDevice($this->actor);
        $response = $this->postJson('/api/v1/reports/stock/exports', ['site_ids' => [$this->site->id]], ['Idempotency-Key' => 'api-export'])
            ->assertOk()->assertJsonPath('data.type', 'REPORT_EXPORT')->assertJsonMissingPath('data.storage_path')
            ->assertJsonMissingPath('data.csv_content')->assertJsonMissingPath('data.source_manifest');
        $this->getJson($response->json('data.download_url'))->assertOk()->assertHeader('X-Content-SHA256', $response->json('data.sha256'));
    }

    public function test_implicit_scope_replay_keeps_the_original_site_context_when_another_site_is_assigned(): void
    {
        $service = app(ReportExportService::class);
        $first = $service->create($this->actor, 'stock', 'implicit-scope-export', []);
        $other = Site::factory()->create(['id' => '00000000-0000-4000-8000-000000000001']);
        $this->actor->sites()->attach($other);
        $again = $service->create($this->actor, 'stock', 'implicit-scope-export', []);
        $this->assertEquals($first, $again);
        $this->assertSame([$this->site->id], ReportExport::query()->sole()->scope_site_ids);
        $this->assertSame(1, ReportExport::query()->count());
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function makeExport(string $kind = 'stock', array $extra = []): array
    {
        return app(ReportExportService::class)->create($this->actor, $kind, 'export-default', ['site_ids' => [$this->site->id], ...$extra]);
    }
}
