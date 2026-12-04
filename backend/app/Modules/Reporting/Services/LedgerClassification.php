<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Services;

use App\Support\Errors\DomainError;

final class LedgerClassification
{
    /** @param array<string, mixed> $row */
    public function classify(array $row): string
    {
        $site = $row['location_type'] === 'SITE';
        $positive = ! str_starts_with($row['qty_delta'], '-');

        return match ($row['event_type']) {
            'OPENING' => 'OPENING', 'SUPPLIER_RECEIPT' => 'SUPPLIER_RECEIPT',
            'SALE' => 'SALE', 'SALE_VOID' => 'SALE_VOID', 'SALE_RETURN' => 'SALE_RETURN',
            'WASTE' => 'WASTE_SITE', 'TRANSIT_WASTE' => 'WASTE_TRANSIT',
            'CONDITION_CHANGE' => $positive ? 'CONDITION_IN' : 'CONDITION_OUT',
            'COUNT_ADJUSTMENT' => 'COUNT_ADJUSTMENT', 'COUNT_COMPENSATION' => 'COUNT_COMPENSATION',
            'ADMIN_STOCK_ADJUSTMENT' => 'ADMIN_STOCK_ADJUSTMENT',
            'TRANSFER_DISPATCH' => $site ? 'TRANSFER_OUT' : 'TRANSFER_TRANSIT_IN',
            'TRANSFER_RECEIPT' => $site ? 'TRANSFER_IN' : 'TRANSFER_TRANSIT_OUT',
            'TRANSFER_RETURN_RECEIPT' => $site ? 'TRANSFER_RETURN_IN' : 'TRANSFER_RETURN_TRANSIT_OUT',
            'TRANSFER_ADDITIONAL_DISPATCH' => $site ? 'ADDITIONAL_TRANSFER_OUT' : 'ADDITIONAL_TRANSFER_TRANSIT_IN',
            'TRANSFER_ADDITIONAL_RECEIPT' => $site ? 'ADDITIONAL_TRANSFER_IN' : 'ADDITIONAL_TRANSFER_TRANSIT_OUT',
            default => throw new DomainError('REPORT_STOCK_CLASSIFICATION_UNSUPPORTED', 'Có loại phát sinh kho chưa được phân loại trong báo cáo.'),
        };
    }
}
