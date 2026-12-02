<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Validation\ValidationException;

final class OpeningCatalog
{
    /** @param list<array<string, mixed>> $lines Normalized opening lines. */
    public function assertActiveNewLots(array $lines): void
    {
        $productIds = [];
        $supplierIds = [];
        foreach ($lines as $line) {
            if (($line['lot_id'] ?? null) !== null) {
                continue;
            }
            $productIds[(string) $line['product_id']] = true;
            if (($line['supplier_id'] ?? null) !== null) {
                $supplierIds[(string) $line['supplier_id']] = true;
            }
        }

        // Both commands call this after locking the site and source header, and
        // only inside their new-command transaction. Historical replay bypasses it.
        $products = Product::query()->whereIn('id', array_keys($productIds))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $suppliers = Supplier::query()->whereIn('id', array_keys($supplierIds))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $errors = [];
        foreach ($lines as $index => $line) {
            if (($line['lot_id'] ?? null) !== null) {
                continue;
            }
            if (! $products->get((string) $line['product_id'])?->is_active) {
                $errors['lines.'.$index.'.product_id'] = 'Sản phẩm đã ngừng dùng hoặc không còn tồn tại. Hãy chọn sản phẩm đang hoạt động.';
            }
            if (($line['supplier_id'] ?? null) !== null && ! $suppliers->get((string) $line['supplier_id'])?->is_active) {
                $errors['lines.'.$index.'.supplier_id'] = 'Nhà cung cấp đã ngừng dùng hoặc không còn tồn tại. Hãy chọn nhà cung cấp đang hoạt động.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
