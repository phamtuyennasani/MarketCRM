<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\User;
use App\Modules\Reporting\Financial\Data\FinancialReportFilters;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Modules\Reporting\Financial\Services\FinancialReportExportService;
use App\Support\Errors\RequestKeyConflict;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Feature\Payments\CashClose\CashCloseCommandTestCase;

final class ExportTest extends CashCloseCommandTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->prepareCheckout();
    }

    public function test_real_debt_report_exports_full_snapshot_with_one_durable_claim_and_no_file_before_download(): void
    {
        $this->customer->update(['name' => '=HYPERLINK("https://example.test")']);
        $input = $this->inputForExport();
        $before = RequestResult::query()->count();
        $result = $this->service()->create($this->actor, 'pay_receivables', 'b18-export', $input);
        $record = ReportExport::query()->sole();
        $this->assertSame('1000000', $record->result_snapshot['summary']['closing_amount']);
        $this->assertFalse($record->costs_included);
        $this->assertSame([], $record->cost_versions);
        $this->assertSame($input['expected_source_fingerprint'], $record->result_snapshot['source_fingerprint']);
        $this->assertArrayNotHasKey('_source_manifest', $record->result_snapshot);
        $this->assertNotEmpty($record->source_manifest['export_request']['id']);
        $this->assertSame($before + 1, RequestResult::query()->count());
        $this->assertSame(1, AuditLog::query()->where('operation', FinancialReportExportService::OPERATION)->where('action', FinancialReportExportService::OPERATION)->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(strlen($record->csv_content), $result['size']);
        $this->assertSame(hash('sha256', $record->csv_content), $result['sha256']);
        $this->assertStringContainsString("'=HYPERLINK", $record->csv_content);
        $this->assertStringContainsString('1000000', $record->csv_content);
        foreach (['storage_path', 'csv_content', 'source_manifest', 'result_snapshot', 'permission_requirements'] as $private) {
            $this->assertArrayNotHasKey($private, $result);
        }
        $this->assertSame('/api/v1/reports/payments/exports/'.$record->id, $result['download_url']);
    }

    public function test_stale_current_prefix_rejects_without_artifact_request_audit_or_file(): void
    {
        $input = $this->inputForExport();
        $this->collect('200000', 'b18-after-screen');
        $before = $this->rowDigests();
        $this->domain('FINANCIAL_REPORT_STALE', fn () => $this->service()->create($this->actor, 'pay_receivables', 'b18-stale', $input));
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_download_repairs_cache_and_replay_retains_old_snapshot_after_actual_collection(): void
    {
        $input = $this->inputForExport();
        $first = $this->service()->create($this->actor, 'pay_receivables', 'b18-stable', $input);
        $raw = ReportExport::query()->sole()->getRawOriginal();
        $this->collect('200000', 'b18-later-collection');
        $before = $this->rowDigests();
        $this->assertCommandResultSame($first, $this->service()->create($this->actor, 'pay_receivables', 'b18-stable', $input));
        $this->assertSame($raw, ReportExport::query()->sole()->getRawOriginal());
        $file = $this->service()->download($this->actor, $first['export_id']);
        $this->assertSame($first['sha256'], hash_file('sha256', $file['path']));
        $this->assertSame(0600, fileperms($file['path']) & 0777);
        file_put_contents($file['path'], 'damaged');
        $fixed = $this->service()->download($this->actor, $first['export_id']);
        $this->assertSame($first['sha256'], hash_file('sha256', $fixed['path']));
        unlink($fixed['path']);
        $this->assertFileExists($this->service()->download($this->actor, $first['export_id'])['path']);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_metadata_download_and_replay_require_owner_and_current_saved_optional_cash_scope(): void
    {
        $this->collect('100000', 'b18-optional-cash-receipt');
        $count = $this->closeCashCount($this->beginCashCount());
        $screen = app(FinancialReportQuery::class)->read($this->actor, 'pay_collections', ['site_ids' => [$this->site->id], 'mode' => 'ORIGINAL']);
        $input = [...app(FinancialReportFilters::class)->requestValues($screen['filters']), 'expected_source_fingerprint' => $screen['source_fingerprint']];
        $first = $this->service()->create($this->actor, 'pay_collections', 'b18-rights', $input);
        $this->service()->download($this->actor, $first['export_id']);
        $this->assertContains('cash.view', ReportExport::query()->sole()->permission_requirements);
        $this->assertSame($count->id, ReportExport::query()->sole()->result_snapshot['rows'][0]['cash_count_id']);
        $this->assertContains($count->id, array_column(ReportExport::query()->sole()->result_snapshot['rows'][0]['source_refs'], 'id'));
        try {
            $this->service()->metadata(User::factory()->create(), $first['export_id']);
            $this->fail('Other owner must not receive metadata.');
        } catch (AuthorizationException $error) {
            $this->assertNotEmpty($error->getMessage());
        }
        $this->actor->roles()->firstOrFail()->permissions()->detach(Permission::query()->where('code', 'cash.view')->sole()->id);
        $before = $this->rowDigests();
        foreach ([fn () => $this->service()->metadata($this->actor, $first['export_id']),
            fn () => $this->service()->download($this->actor, $first['export_id']),
            fn () => $this->service()->create($this->actor, 'pay_collections', 'b18-rights', $input)] as $action) {
            try {
                $action();
                $this->fail('Current captured rights must still hold.');
            } catch (AuthorizationException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_strict_fingerprint_and_unknown_filter_fail_before_any_claim(): void
    {
        $input = $this->inputForExport();
        $before = $this->rowDigests();
        foreach ([array_diff_key($input, ['expected_source_fingerprint' => true]), [...$input, 'expected_source_fingerprint' => true], [...$input, 'include_costs' => true]] as $invalid) {
            try {
                $this->service()->create($this->actor, 'pay_receivables', 'b18-invalid', $invalid);
                $this->fail('The input must be strict.');
            } catch (ValidationException $error) {
                $this->assertNotEmpty($error->errors());
            }
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_same_key_different_payload_conflicts_and_implicit_scope_replay_keeps_original_site(): void
    {
        $input = $this->inputForExport(false);
        $first = $this->service()->create($this->actor, 'pay_receivables', 'b18-implicit', $input);
        $other = Site::factory()->create(['id' => '00000000-0000-4000-8000-000000000001']);
        $this->actor->sites()->attach($other);
        $this->assertCommandResultSame($first, $this->service()->create($this->actor, 'pay_receivables', 'b18-implicit', $input));
        $this->assertSame([$this->site->id], ReportExport::query()->sole()->scope_site_ids);
        $this->expectException(RequestKeyConflict::class);
        $this->service()->create($this->actor, 'pay_receivables', 'b18-implicit', [...$input, 'expected_source_fingerprint' => str_repeat('b', 64)]);
    }

    public function test_actual_artifact_fault_rolls_back_claim_audit_and_snapshot_together(): void
    {
        $input = $this->inputForExport();
        $before = $this->rowDigests();
        $fault = false;
        DB::listen(function ($query) use (&$fault): void {
            if (! $fault && str_starts_with(strtolower($query->sql), 'insert into `report_exports`')) {
                $fault = true;
                throw new RuntimeException('b18-artifact-fault');
            }
        });
        try {
            $this->service()->create($this->actor, 'pay_receivables', 'b18-fault', $input);
            $this->fail('Expected actual insert fault.');
        } catch (RuntimeException $error) {
            $this->assertSame('b18-artifact-fault', $error->getMessage());
        }
        $this->assertTrue($fault);
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_committed_lookup_and_direct_replay_reject_cross_artifact_claim_rebinding(): void
    {
        $input = $this->inputForExport();
        $first = $this->service()->create($this->actor, 'pay_receivables', 'b18-original', $input);
        $second = $this->service()->create($this->actor, 'pay_receivables', 'b18-other', $input);
        $claim = RequestResult::query()->where('operation', FinancialReportExportService::OPERATION)->where('request_key', 'b18-original')->sole();
        $this->assertCommandResultSame($first, $this->service()->result($this->actor, $claim, $first));
        DB::table('request_results')->where('id', $claim->id)->update(['result_reference' => $second['export_id'], 'result_payload' => json_encode($second, JSON_THROW_ON_ERROR)]);
        $claim->refresh();
        $before = $this->rowDigests();
        $this->domain('FINANCIAL_REPORT_EXPORT_INTEGRITY_FAILED', fn () => $this->service()->result($this->actor, $claim, $second));
        $this->domain('FINANCIAL_REPORT_EXPORT_INTEGRITY_FAILED', fn () => $this->service()->create($this->actor, 'pay_receivables', 'b18-original', $input));
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_corrupted_durable_csv_is_rejected_even_when_cache_exists(): void
    {
        $result = $this->service()->create($this->actor, 'pay_receivables', 'b18-corruption', $this->inputForExport());
        $this->service()->download($this->actor, $result['export_id']);
        $record = ReportExport::query()->sole();
        $content = $record->csv_content;
        $content[strlen($content) - 1] = 'x';
        DB::table('report_exports')->where('id', $record->id)->update(['csv_content' => $content]);
        $before = $this->rowDigests();
        $this->domain('FINANCIAL_REPORT_EXPORT_INTEGRITY_FAILED', fn () => $this->service()->download($this->actor, $result['export_id']));
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_six_export_kinds_capture_all_rows_with_same_query_fingerprint_after_real_checkout_and_collection(): void
    {
        $this->checkout('250000', 'b18-export-checkout');
        $this->collect('50000', 'b18-export-collection');
        foreach (['pay_revenue', 'pay_collections', 'pay_receivables', 'pay_refunds', 'pay_cash', 'pay_handovers'] as $kind) {
            $query = app(FinancialReportQuery::class);
            $report = $query->read($this->actor, $kind, ['site_ids' => [$this->site->id], 'per_page' => 1]);
            $values = app(FinancialReportFilters::class)->requestValues($report['filters']);
            $all = $query->read($this->actor, $kind, $values, true);
            $this->assertSame($report['source_fingerprint'], $all['source_fingerprint']);
            $result = $this->service()->create($this->actor, $kind, 'b18-all-'.$kind,
                [...$values, 'expected_source_fingerprint' => $report['source_fingerprint']]);
            $record = ReportExport::query()->whereKey($result['export_id'])->firstOrFail();
            $this->assertCommandResultSame($report['summary'], $record->result_snapshot['summary']);
            $this->assertSame(count($all['rows']), count($record->result_snapshot['rows']));
            $this->assertSame($kind, $record->kind);
            $this->assertSame($result['sha256'], hash('sha256', $record->csv_content));
        }
        $this->assertSame(6, ReportExport::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_full_artifact_metadata_download_and_replay_are_unavailable_under_core_runtime(): void
    {
        $input = $this->inputForExport();
        $result = $this->service()->create($this->actor, 'pay_receivables', 'b18-profile', $input);
        $before = $this->rowDigests();
        config(['crm.schema_profile' => 'core']);
        try {
            foreach ([fn () => $this->service()->metadata($this->actor, $result['export_id']),
                fn () => $this->service()->download($this->actor, $result['export_id']),
                fn () => $this->service()->create($this->actor, 'pay_receivables', 'b18-profile', $input)] as $action) {
                $this->domain('PAYMENTS_MODULE_UNAVAILABLE', $action);
            }
        } finally {
            config(['crm.schema_profile' => 'full']);
        }
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** @return array<string,mixed> */
    private function inputForExport(bool $explicitScope = true): array
    {
        $report = app(FinancialReportQuery::class)->read($this->actor, 'pay_receivables', ['site_ids' => [$this->site->id]]);
        $values = app(FinancialReportFilters::class)->requestValues($report['filters']);
        if (! $explicitScope) {
            unset($values['site_ids']);
        }

        return [...$values, 'expected_source_fingerprint' => $report['source_fingerprint']];
    }

    private function service(): FinancialReportExportService
    {
        return app(FinancialReportExportService::class);
    }
}
