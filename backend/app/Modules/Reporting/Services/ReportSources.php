<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Services;

use App\Models\InventoryAdjustment;
use App\Models\TransferCompensationPosting;
use App\Models\TransferReceipt;
use App\Models\TransferReturnReceipt;
use App\Models\TransferTransitWaste;
use App\Models\User;
use App\Modules\Identity\Access;

final class ReportSources
{
    public function __construct(private Access $access) {}

    /** @return array<string, mixed> */
    public function make(User $actor, string $type, string $id, string $site, string $postedAt, ?string $eventId = null): array
    {
        [$permission, $route] = match ($type) {
            'OPENING' => ['stock.view', '/crm/opening-balances/'.$id],
            'GOODS_RECEIPT' => ['goods-receipts.view', '/crm/goods-receipts/'.$id],
            'SALE' => ['sales.view', '/crm/sales/'.$id],
            'SALE_CORRECTION' => ['sales.view', '/crm/sale-corrections/'.$id],
            'SALE_RETURN' => ['sales.view', '/crm/returns/'.$id],
            'WASTE_DOCUMENT', 'SALE_RETURN_WASTE', 'STOCK_COUNT_WASTE' => ['stock.view', '/crm/waste/'.$id],
            'STOCK_CONDITION_CHANGE' => ['stock.view', '/crm/stock/condition-changes/'.$id],
            'STOCK_COUNT_ADJUSTMENT' => ['stock.view', $this->countRoute($id)],
            'ADMIN_STOCK_ADJUSTMENT' => ['stock.view', '/crm/stock-adjustments/'.$id],
            'TRANSFER' => ['transfers.view', '/crm/transfers/'.$id],
            'TRANSFER_RECEIPT' => ['transfers.view', '/crm/transfers/'.TransferReceipt::on('mysql_report')->findOrFail($id)->transfer_id],
            'TRANSFER_TRANSIT_WASTE' => ['transfers.view', '/crm/transfers/'.TransferTransitWaste::on('mysql_report')->findOrFail($id)->transfer_id],
            'TRANSFER_RETURN_RECEIPT' => ['transfers.view', $this->returnRoute($id)],
            'TRANSFER_COMPENSATION_POSTING' => ['transfers.view', $this->compensationRoute($id)],
            default => ['stock.view', null],
        };
        $allowed = $route !== null && $this->access->allows($actor, $permission, $site);
        if (in_array($type, ['WASTE_DOCUMENT', 'SALE_RETURN_WASTE', 'STOCK_COUNT_WASTE', 'STOCK_CONDITION_CHANGE', 'STOCK_COUNT_ADJUSTMENT'], true)) {
            $allowed = $allowed && $this->access->allows($actor, 'shifts.view', $site);
        }

        return ['type' => $type, 'id' => $id, 'event_id' => $eventId, 'site_id' => $site, 'posted_at' => $postedAt,
            'can_view' => $allowed, 'route' => $allowed ? $route : null];
    }

    private function countRoute(string $id): string
    {
        return '/crm/stock-counts/'.InventoryAdjustment::on('mysql_report')->findOrFail($id)->stock_count_id;
    }

    private function returnRoute(string $id): string
    {
        $receipt = TransferReturnReceipt::on('mysql_report')->findOrFail($id);

        return '/crm/transfers/'.$receipt->transfer_id.'/returns/'.$receipt->resolution_id;
    }

    private function compensationRoute(string $id): string
    {
        $posting = TransferCompensationPosting::on('mysql_report')->findOrFail($id);

        return '/crm/transfers/'.$posting->transfer_id.'/compensations/'.$posting->compensation_id.'/postings/'.$posting->id;
    }
}
