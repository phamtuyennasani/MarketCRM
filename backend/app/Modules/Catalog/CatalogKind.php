<?php

namespace App\Modules\Catalog;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Reason;
use App\Models\Supplier;

enum CatalogKind: string
{
    case Products = 'products';
    case Suppliers = 'suppliers';
    case Customers = 'customers';
    case Reasons = 'reasons';

    /** @return class-string<CatalogRecord> */
    public function model(): string
    {
        return match ($this) {
            self::Products => Product::class,
            self::Suppliers => Supplier::class,
            self::Customers => Customer::class,
            self::Reasons => Reason::class,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Products => 'Sản phẩm',
            self::Suppliers => 'Nhà cung cấp',
            self::Customers => 'Khách hàng',
            self::Reasons => 'Lý do hao hụt và điều chỉnh',
        };
    }

    public function viewPermission(): string
    {
        return match ($this) {
            self::Products, self::Reasons => 'catalog.view',
            self::Suppliers => 'suppliers.view',
            self::Customers => 'customers.view',
        };
    }

    public function managePermission(): string
    {
        return match ($this) {
            self::Products, self::Reasons => 'catalog.manage',
            self::Suppliers => 'suppliers.manage',
            self::Customers => 'customers.manage',
        };
    }

    /** @return list<string> */
    public function fields(): array
    {
        return ['code', 'name', ...match ($this) {
            self::Products => ['category', 'image_attachment_id', 'unit'],
            self::Suppliers => ['phone', 'address', 'contact', 'notes'],
            self::Customers => ['phone', 'address', 'notes', 'type'],
            self::Reasons => ['type'],
        }, 'is_active'];
    }
}
