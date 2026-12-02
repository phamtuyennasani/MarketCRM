<?php

namespace App\Models;

use App\Modules\Catalog\CatalogRecord;
use Database\Factories\Catalog\ReasonFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/** @property string $type */
class Reason extends CatalogRecord
{
    /** @use HasFactory<ReasonFactory> */
    use HasFactory;

    protected static function newFactory(): ReasonFactory
    {
        return ReasonFactory::new();
    }
}
