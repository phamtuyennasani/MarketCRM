<?php

namespace App\Models;

use Database\Factories\Catalog\AttachmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property string|null $bound_source_type
 * @property string|null $bound_source_id
 */
class Attachment extends CrmModel
{
    /** @use HasFactory<AttachmentFactory> */
    use HasFactory;

    protected $hidden = ['path', 'disk'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    protected static function newFactory(): AttachmentFactory
    {
        return AttachmentFactory::new();
    }
}
