<?php

namespace App\Modules\Catalog;

use App\Models\CrmModel;
use App\Support\Errors\DomainError;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 * @property int $version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
abstract class CatalogRecord extends CrmModel
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new DomainError('CATALOG_DELETE_FORBIDDEN', 'Danh mục chỉ được ngừng sử dụng để giữ lịch sử.'));
    }
}
