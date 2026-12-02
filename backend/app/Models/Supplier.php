<?php

namespace App\Models;

use App\Modules\Catalog\CatalogRecord;
use Database\Factories\Catalog\SupplierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $contact
 * @property string|null $notes
 */
class Supplier extends CatalogRecord
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory;

    protected static function newFactory(): SupplierFactory
    {
        return SupplierFactory::new();
    }
}
