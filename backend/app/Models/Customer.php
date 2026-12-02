<?php

namespace App\Models;

use App\Modules\Catalog\CatalogRecord;
use Database\Factories\Catalog\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property string|null $phone
 * @property string|null $phone_normalized
 * @property string|null $address
 * @property string|null $notes
 * @property string $type
 */
class Customer extends CatalogRecord
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }
}
