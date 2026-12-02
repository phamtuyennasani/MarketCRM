<?php

namespace App\Models;

use App\Modules\Catalog\CatalogRecord;
use Database\Factories\Catalog\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property string|null $category
 * @property string|null $image_attachment_id
 * @property string $unit
 */
class Product extends CatalogRecord
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }
}
