<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $created_by
 * @property string $site_id
 * @property string $kind
 * @property string $status
 * @property int $version
 * @property bool $costs_included
 * @property list<string> $scope_site_ids
 * @property list<string> $permission_requirements
 * @property array<string, mixed> $filters
 * @property list<array<string, mixed>> $cost_versions
 * @property array<string, mixed> $result_snapshot
 * @property array<string, mixed> $source_manifest
 * @property string $csv_content
 * @property CarbonImmutable $as_of
 * @property CarbonImmutable $cost_as_of
 * @property CarbonImmutable $data_as_of
 * @property string $disk
 * @property string $storage_path
 * @property string $filename
 * @property string $mime_type
 * @property int $size
 * @property string $sha256
 * @property CarbonImmutable $created_at
 */
class ReportExport extends CrmModel
{
    protected $table = 'report_exports';

    protected $hidden = ['csv_content', 'source_manifest', 'result_snapshot', 'disk', 'storage_path', 'permission_requirements'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'costs_included' => 'boolean', 'scope_site_ids' => 'array', 'permission_requirements' => 'array',
            'filters' => 'array', 'cost_versions' => 'array', 'source_manifest' => 'array', 'result_snapshot' => 'array', 'size' => 'integer',
            'as_of' => 'immutable_datetime', 'cost_as_of' => 'immutable_datetime', 'data_as_of' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
