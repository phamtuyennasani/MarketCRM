<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Models\ReportExport;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Reporting\Financial\Data\FinancialReportFilters;
use App\Modules\Reporting\Financial\Data\FinancialReportKinds;
use App\Modules\Reporting\Financial\FinancialReportAccess;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final readonly class FinancialReportExportService
{
    public const string OPERATION = 'financial-reports.export.create';

    public function __construct(private FinancialReportFilters $filters, private FinancialReportAccess $access,
        private FinancialReportQuery $query, private FinancialReportCsv $csv, private CommandRunner $commands,
        private CanonicalPayload $canonical, private AuditWriter $audit) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function create(User $actor, string $kind, string $key, array $input): array
    {
        $expected = $input['expected_source_fingerprint'] ?? null;
        if (! is_string($expected) || preg_match('/\A[0-9a-f]{64}\z/D', $expected) !== 1) {
            throw ValidationException::withMessages(['expected_source_fingerprint' => 'Cần mã đối chiếu từ báo cáo vừa xem.']);
        }
        unset($input['expected_source_fingerprint']);
        $values = $this->filters->validate($kind, $input);
        $previous = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $key)->where('actor_user_id', $actor->id)->first();
        $scope = $previous === null ? $this->access->scope($actor, $kind, $values) : null;
        $siteId = $previous->site_id ?? $scope['site_ids'][0];
        $effective = $scope === null ? $values : [...$values, 'site_ids' => $scope['site_ids']];
        $context = new CommandContext($actor->id, self::OPERATION, $key, $siteId);
        $payload = ['kind' => $kind, 'filters' => $values, 'expected_source_fingerprint' => $expected];

        return $this->commands->run($context, $payload, function () use ($actor, $kind, $effective, $expected, $context, $payload): array {
            $report = $this->query->read($actor, $kind, $effective, true);
            if (! hash_equals($expected, $report['source_fingerprint'])) {
                throw new DomainError('FINANCIAL_REPORT_STALE', 'Nguồn báo cáo đã thay đổi. Hãy xem lại báo cáo trước khi xuất CSV.', 409);
            }
            $scope = $this->capturedScope($kind, $report);
            $this->access->assertCurrent($actor, $scope);
            $claim = RequestResult::query()->where('operation', $context->operation)->where('request_key', $context->requestKey)->sole();
            $manifest = [...$report['_source_manifest'], 'export_request' => ['id' => $claim->id, 'operation' => $claim->operation,
                'request_key' => $claim->request_key, 'actor_user_id' => $claim->actor_user_id, 'site_id' => $claim->site_id,
                'payload_hash' => $claim->payload_hash, 'payload' => $payload]];
            unset($report['_source_manifest']);
            $csv = $this->csv->encode($report);
            $id = (string) Str::uuid();
            $record = ReportExport::query()->create([
                'id' => $id, 'created_by' => $actor->id, 'site_id' => $context->siteId, 'kind' => $kind,
                'status' => 'READY', 'version' => 1, 'costs_included' => false, 'scope_site_ids' => $scope['site_ids'],
                'permission_requirements' => $scope['requirements'], 'filters' => $report['filters'], 'cost_versions' => [],
                'source_manifest' => $manifest, 'result_snapshot' => $report, 'as_of' => $report['as_of'],
                'cost_as_of' => $report['as_of'], 'data_as_of' => $report['data_as_of'], 'disk' => 'local',
                'storage_path' => 'reports/'.$id.'.csv', 'filename' => 'marketcrm-'.$kind.'-'.$id.'.csv',
                'mime_type' => 'text/csv; charset=UTF-8', 'size' => strlen($csv), 'sha256' => hash('sha256', $csv), 'csv_content' => $csv,
            ]);
            $result = $this->publicMetadata($record);
            $this->audit->record($context, self::OPERATION, [], array_intersect_key($result, array_flip(['document_id', 'kind', 'site_id', 'sha256', 'size', 'as_of', 'data_as_of'])), $record->id);

            return $result;
        }, function (array $result, CommandContext $context) use ($actor): void {
            $claim = RequestResult::query()->where('operation', $context->operation)->where('request_key', $context->requestKey)->sole();
            $this->proveResult($actor, $claim, $result);
        });
    }

    /** @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    public function result(User $actor, RequestResult $claim, array $result): array
    {
        if ($claim->posted_at === null || $claim->result_reference !== ($result['export_id'] ?? null)
            || $this->canonical->hash($claim->result_payload ?? []) !== $this->canonical->hash($result)) {
            throw $this->integrity();
        }
        $this->proveResult($actor, $claim, $result);

        return $result;
    }

    /** @param array<string,mixed> $result */
    private function proveResult(User $actor, RequestResult $claim, array $result): void
    {
        $record = ReportExport::query()->whereKey($result['export_id'] ?? '')->firstOrFail();
        $this->authorize($actor, $record);
        $proof = $record->source_manifest['export_request'] ?? [];
        $expected = ['id' => $claim->id, 'operation' => self::OPERATION, 'request_key' => $claim->request_key,
            'actor_user_id' => $actor->id, 'site_id' => $record->site_id, 'payload_hash' => $claim->payload_hash,
            'payload' => $proof['payload'] ?? []];
        if ($claim->operation !== self::OPERATION || $claim->actor_user_id !== $actor->id || $claim->site_id !== $record->site_id
            || ($claim->posted_at !== null && $claim->result_reference !== $record->id)
            || $record->created_by !== $actor->id || $this->canonical->hash($proof) !== $this->canonical->hash($expected)
            || $claim->payload_hash !== $this->canonical->hash(['site_id' => $record->site_id, 'payload' => $expected['payload']])
            || ($expected['payload']['kind'] ?? null) !== $record->kind
            || ($expected['payload']['expected_source_fingerprint'] ?? null) !== ($record->result_snapshot['source_fingerprint'] ?? null)
            || $this->canonical->hash($result) !== $this->canonical->hash($this->publicMetadata($record))) {
            throw $this->integrity();
        }
    }

    /** @return array<string,mixed> */
    public function metadata(User $actor, string $id): array
    {
        $record = ReportExport::query()->findOrFail($id);
        $this->authorize($actor, $record);

        return $this->publicMetadata($record);
    }

    /** @return array{path:string,filename:string,mime:string,sha256:string} */
    public function download(User $actor, string $id): array
    {
        $record = ReportExport::query()->findOrFail($id);
        $this->authorize($actor, $record);
        $disk = Storage::disk('local');
        $disk->makeDirectory('reports');
        $path = $disk->path($record->storage_path);
        if (! is_file($path) || filesize($path) !== $record->size || hash_file('sha256', $path) !== $record->sha256) {
            $temporary = tempnam(dirname($path), '.financial-csv-');
            if ($temporary === false) {
                throw new RuntimeException('Cannot materialize financial CSV.');
            }
            try {
                if (! chmod($temporary, 0600) || file_put_contents($temporary, $record->csv_content, LOCK_EX) !== $record->size || ! rename($temporary, $path)) {
                    throw new RuntimeException('Cannot materialize complete financial CSV.');
                }
            } finally {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
        }
        $this->authorize($actor, $record);

        return ['path' => $path, 'filename' => $record->filename, 'mime' => $record->mime_type, 'sha256' => $record->sha256];
    }

    private function authorize(User $actor, ReportExport $record): void
    {
        $this->access->export($actor, $record);
        $this->access->assertCurrent($actor, $this->capturedScope($record->kind, $record->result_snapshot));
        if ($record->status !== 'READY' || $record->version !== 1 || $record->costs_included || $record->cost_versions !== []
            || $record->disk !== 'local' || $record->storage_path !== 'reports/'.$record->id.'.csv'
            || $record->mime_type !== 'text/csv; charset=UTF-8' || strlen($record->csv_content) !== $record->size
            || ! hash_equals($record->sha256, hash('sha256', $record->csv_content))
            || ($record->result_snapshot['kind'] ?? null) !== $record->kind
            || ($record->source_manifest['source_fingerprint'] ?? null) !== ($record->result_snapshot['source_fingerprint'] ?? null)
            || $this->canonical->hash($record->filters) !== $this->canonical->hash($record->result_snapshot['filters'] ?? [])
            || $this->canonical->hash($record->scope_site_ids) !== $this->canonical->hash($record->result_snapshot['scope']['site_ids'] ?? [])
            || $record->csv_content !== $this->csv->encode($record->result_snapshot)) {
            throw new DomainError('FINANCIAL_REPORT_EXPORT_INTEGRITY_FAILED', 'Bản CSV lưu không khớp metadata hoặc checksum.', 409);
        }
    }

    /** @param array<string,mixed> $report
     * @return array{site_ids:list<string>,requirements:list<string>}
     */
    private function capturedScope(string $kind, array $report): array
    {
        $requirements = FinancialReportKinds::requirements($kind);
        if (($report['scope']['customer_details'] ?? false) || isset($report['filters']['customer_id'])) {
            $requirements[] = 'customers.view';
        }
        if (($report['scope']['sale_details'] ?? false) || isset($report['filters']['seller_id'])) {
            $requirements[] = 'sales.view';
        }

        if ($report['scope']['cash_details'] ?? false) {
            $requirements[] = 'cash.view';
        }

        return ['site_ids' => $report['scope']['site_ids'], 'requirements' => array_values(array_unique($requirements))];
    }

    private function integrity(): DomainError
    {
        return new DomainError('FINANCIAL_REPORT_EXPORT_INTEGRITY_FAILED', 'Kết quả xuất báo cáo không khớp chứng từ đã lưu.', 409);
    }

    /** @return array<string,mixed> */
    private function publicMetadata(ReportExport $record): array
    {
        return ['document_id' => $record->id, 'export_id' => $record->id, 'type' => 'REPORT_EXPORT', 'site_id' => $record->site_id,
            'kind' => $record->kind, 'status' => $record->status, 'version' => $record->version,
            'filename' => $record->filename, 'mime_type' => $record->mime_type, 'size' => $record->size, 'sha256' => $record->sha256,
            'as_of' => $record->as_of->utc()->format('Y-m-d\TH:i:s.u\Z'), 'data_as_of' => $record->data_as_of->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'created_at' => $record->created_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'download_url' => '/api/v1/reports/payments/exports/'.$record->id];
    }
}
