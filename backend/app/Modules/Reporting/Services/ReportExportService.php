<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Services;

use App\Models\ReportExport;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Reporting\Data\ReportFilters;
use App\Modules\Reporting\Financial\FinancialReportAccess;
use App\Modules\Reporting\Queries\ReportQuery;
use App\Modules\Reporting\ReportingAccess;
use App\Modules\Reporting\Resources\ReportLabels;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final readonly class ReportExportService
{
    public const string OPERATION = 'reports.export.create';

    public function __construct(private ReportFilters $filters, private ReportingAccess $access, private ReportQuery $query,
        private CommandRunner $commands, private AuditWriter $audit) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function create(User $actor, string $kind, string $requestKey, array $input): array
    {
        $values = $this->filters->validate($kind, $input);
        $previous = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $requestKey)->where('actor_user_id', $actor->id)->first();
        // Replaying an implicit scope must retain the original context, even
        // when a newly assigned site now sorts ahead of the original first site.
        $scope = $previous === null ? $this->access->scope($actor, $kind, $values) : null;
        $siteId = $previous->site_id ?? $scope['site_ids'][0];
        $effective = $scope === null ? $values : [...$values, 'site_ids' => $scope['site_ids']];
        $context = new CommandContext($actor->id, self::OPERATION, $requestKey, $siteId);

        return $this->commands->run($context, ['kind' => $kind, 'filters' => $values], function () use ($actor, $kind, $effective, $context): array {
            $report = $this->query->read($actor, $kind, $effective, true);
            $scope = $this->access->scope($actor, $kind, $report['filters']);
            $this->access->assertCurrent($actor, $scope);
            $manifest = $report['_source_manifest'];
            unset($report['_source_manifest']);
            $requirements = $scope['requirements'];
            if ($scope['stock_included']) {
                $requirements[] = 'stock.view';
            }
            $csv = $this->csv($report);
            $id = (string) Str::uuid();
            $record = ReportExport::query()->create([
                'id' => $id, 'created_by' => $actor->id, 'site_id' => $context->siteId, 'kind' => $kind, 'status' => 'READY', 'version' => 1,
                'costs_included' => $report['cost_scope']['included'], 'scope_site_ids' => $scope['site_ids'],
                'permission_requirements' => array_values(array_unique($requirements)), 'filters' => $report['filters'],
                'cost_versions' => $report['cost_versions'] ?? [], 'source_manifest' => $manifest, 'result_snapshot' => $report,
                'as_of' => $report['as_of'], 'cost_as_of' => $report['cost_as_of'], 'data_as_of' => $report['data_as_of'],
                'disk' => 'local', 'storage_path' => 'reports/'.$id.'.csv', 'filename' => 'marketcrm-'.$kind.'-'.$id.'.csv',
                'mime_type' => 'text/csv; charset=UTF-8', 'size' => strlen($csv), 'sha256' => hash('sha256', $csv), 'csv_content' => $csv,
            ]);
            $result = $this->publicMetadata($record);
            $this->audit->record($context, self::OPERATION, [], array_intersect_key($result, array_flip(['document_id', 'kind', 'site_id', 'sha256', 'size', 'as_of', 'cost_as_of', 'data_as_of'])), $record->id);

            return $result;
        }, fn (array $result) => $this->authorize($actor, ReportExport::query()->whereKey($result['export_id'])->firstOrFail()));
    }

    public function authorize(User $actor, ReportExport $export): void
    {
        if (str_starts_with($export->kind, 'pay_')) {
            app(FinancialReportAccess::class)->export($actor, $export);

            return;
        }
        $this->access->export($actor, $export);
    }

    /** @return array<string, mixed> */
    public function metadata(User $actor, string $id): array
    {
        $record = ReportExport::query()->findOrFail($id);
        $this->authorize($actor, $record);

        return $this->publicMetadata($record);
    }

    /** @return array{path: string, filename: string, mime: string, sha256: string} */
    public function download(User $actor, string $id): array
    {
        $record = ReportExport::query()->findOrFail($id);
        $this->authorize($actor, $record);
        $this->integrity($record);
        $disk = Storage::disk('local');
        $disk->makeDirectory('reports');
        $path = $disk->path($record->storage_path);
        // The database artifact is authoritative; the private file is disposable.
        // Unique temporary file + atomic rename avoids serving a partial writer.
        if (! is_file($path) || filesize($path) !== $record->size || hash_file('sha256', $path) !== $record->sha256) {
            $temporary = tempnam(dirname($path), '.csv-');
            if ($temporary === false) {
                throw new RuntimeException('Cannot materialize report CSV.');
            }
            try {
                if (file_put_contents($temporary, $record->csv_content, LOCK_EX) !== $record->size || ! rename($temporary, $path)) {
                    throw new RuntimeException('Cannot materialize complete report CSV.');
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

    private function integrity(ReportExport $record): void
    {
        if (strlen($record->csv_content) !== $record->size || ! hash_equals($record->sha256, hash('sha256', $record->csv_content))) {
            throw new DomainError('REPORT_EXPORT_INTEGRITY_FAILED', 'Bản CSV lưu bị sai checksum; cần kiểm tra dữ liệu nguồn.', 409);
        }
    }

    /** @return array<string, mixed> */
    private function publicMetadata(ReportExport $record): array
    {
        return ['document_id' => $record->id, 'export_id' => $record->id, 'type' => 'REPORT_EXPORT', 'site_id' => $record->site_id,
            'kind' => $record->kind, 'status' => $record->status, 'filename' => $record->filename, 'mime_type' => $record->mime_type,
            'size' => $record->size, 'sha256' => $record->sha256, 'as_of' => $record->as_of->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'cost_as_of' => $record->cost_as_of->utc()->format('Y-m-d\TH:i:s.u\Z'), 'data_as_of' => $record->data_as_of->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'created_at' => $record->created_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'download_url' => '/api/v1/report-exports/'.$record->id];
    }

    /** @param array<string, mixed> $report */
    private function csv(array $report): string
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Cannot prepare report CSV.');
        }
        try {
            fwrite($stream, "\xEF\xBB\xBF");
            $write = static function (array $cells) use ($stream): void {
                $cells = array_map(static function (mixed $cell): string {
                    $value = $cell === null ? 'Chưa xác định' : (is_bool($cell) ? ($cell ? 'Có' : 'Không') : (string) $cell);
                    if (! preg_match('/\A-?\d+(?:\.\d+)?\z/D', $value) && preg_match('/\A[\x00-\x20]*[=+\-@]/', $value)) {
                        return "'".$value;
                    }

                    return $value;
                }, $cells);
                if (fputcsv($stream, $cells, ',', '"', '', "\r\n") === false) {
                    throw new RuntimeException('Cannot write report CSV.');
                }
            };
            $write(['MarketCRM', ReportLabels::KINDS[$report['kind']]]);
            foreach (['as_of', 'cost_as_of', 'data_as_of'] as $field) {
                $write([$field, $report[$field]]);
            }
            $write(['Bộ lọc', json_encode($report['filters'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]);
            $write(['Tổng hợp', 'Giá trị']);
            foreach ($this->flatten($report['summary']) as $key => $value) {
                $write([$key, $value]);
            }
            $write([]);
            $flatRows = array_map(fn (array $row): array => $this->flatten($row), $report['rows']);
            $columns = [];
            foreach ($flatRows as $row) {
                $columns = array_values(array_unique([...$columns, ...array_keys($row)]));
            }
            $write($columns);
            foreach ($flatRows as $row) {
                $write(array_map(fn (string $column) => $row[$column] ?? null, $columns));
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) {
                throw new RuntimeException('Cannot read prepared report CSV.');
            }

            return $csv;
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function flatten(array $values, string $prefix = ''): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            $name = $prefix.$key;
            if (is_array($value)) {
                if (array_is_list($value)) {
                    $result[$name] = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                } else {
                    $result += $this->flatten($value, $name.'.');
                }
            } else {
                $result[$name] = $value;
            }
        }

        return $result;
    }
}
