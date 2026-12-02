<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Resources;

final class RevenueSnapshotResource
{
    /** @param array<string, mixed> $totals
     * @return array<string, mixed>|null
     */
    public static function make(array $totals): ?array
    {
        if (! isset($totals['revenue_totals']) || ! is_array($totals['revenue_totals'])) {
            return null;
        }

        return array_intersect_key($totals['revenue_totals'], array_flip(['schema', 'raw_sales_count', 'raw_sales_qty', 'raw_sales_amount',
            'valid_sales_count', 'valid_sales_qty', 'void_count', 'void_qty', 'void_base_amount', 'void_effective_amount', 'linked_void_delta',
            'return_count', 'return_qty', 'return_base_amount', 'return_effective_amount', 'linked_return_delta',
            'return_sellable_qty', 'return_hold_qty', 'return_destroy_qty', 'price_correction_delta', 'net_sales_amount']));
    }
}
