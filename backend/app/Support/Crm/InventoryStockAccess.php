<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\Shift;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\StaffSitePolicy;
use Illuminate\Auth\Access\AuthorizationException;

final readonly class InventoryStockAccess
{
    public function __construct(private Access $access, private StaffSitePolicy $staff) {}

    /** @return array{all_site_ids:list<string>,site_ids:list<string>,adjust_site_ids:list<string>,selected_site_id:?string} */
    public function scope(User $actor, ?string $siteId = null): array
    {
        $grants = $this->access->siteAccess($actor, false);
        $all = array_map('strval', $grants->sitesWith(['stock.view'])->modelKeys());
        sort($all, SORT_STRING);
        if ($all === []) {
            throw new AuthorizationException('Bạn không có quyền xem tồn kho tại sạp được phân công.');
        }
        abort_if($siteId !== null && ! in_array($siteId, $all, true), 404);
        $ids = $siteId === null ? $all : [$siteId];
        $adjust = [];
        if (! $this->staff->requiresSingleSiteForUser($actor)) {
            $counting = Shift::query()->whereIn('site_id', $ids)->where('status', 'COUNTING')->pluck('site_id')->all();
            foreach ($grants->sitesWith(['stock.view', 'inventory.adjust']) as $site) {
                if (in_array($site->id, $ids, true) && $site->is_active && $site->opening_status === 'READY_TO_OPERATE'
                    && ! in_array($site->id, $counting, true)) {
                    $adjust[] = (string) $site->id;
                }
            }
        }
        sort($adjust, SORT_STRING);

        return ['all_site_ids' => $all, 'site_ids' => $ids, 'adjust_site_ids' => $adjust, 'selected_site_id' => $siteId];
    }

    /** @param array{all_site_ids:list<string>,site_ids:list<string>,adjust_site_ids:list<string>,selected_site_id:?string} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        if ($this->scope($actor, $scope['selected_site_id']) !== $scope) {
            throw new AuthorizationException('Quyền xem hoặc khả năng điều chỉnh tồn đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** @return array<string,mixed> */
    public function pagePermissions(User $actor): array
    {
        $used = $this->scope($actor);
        $grants = $this->access->siteAccess($actor, false);
        $requirements = ['dashboard' => [['reports.view', 'sales.view']],
            'sites' => [['identity.manage']], 'users' => [['identity.manage']], 'roles' => [['identity.manage']],
            'products' => [['catalog.view'], ['catalog.manage']], 'reasons' => [['catalog.view'], ['catalog.manage']],
            'suppliers' => [['suppliers.view'], ['suppliers.manage']], 'customers' => [['customers.view'], ['customers.manage']],
            'lots' => [['stock.view']], 'stock-movements' => [['stock.view']], 'lot-costs' => [['costs.view']],
            'opening-balances' => [['stock.view'], ['opening-balances.manage']], 'goods-receipts' => [['goods-receipts.view'], ['goods-receipts.create']],
            'stock-adjustments' => [['stock.view', 'shifts.view']], 'waste-documents' => [['stock.view', 'shifts.view']], 'condition-changes' => [['stock.view', 'shifts.view']],
            'sales' => [['sales.view']], 'returns' => [['sales.view']], 'sale-corrections' => [['sales.view']],
            'payment-receipts' => [['payments.view'], ['cash.view'], ['cash.remit']],
            'return-financial-resolutions' => [['payments.view']], 'refund-obligations' => [['payments.view']],
            'customer-accounts' => [['payments.view', 'customers.view']], 'opening-receivables' => [['receivables.initialize']], 'settlement-corrections' => [['payments.view']],
            'business-periods' => [['periods.manage'], ['shifts.view']], 'shifts' => [['shifts.view']], 'stock-counts' => [['stock.view', 'shifts.view']],
            'cash-sessions' => [['cash.view']], 'cash-sources' => [['cash.view']], 'cash-counts' => [['cash.view']],
            'cash-handovers' => [['cash.view'], ['cash.handover']], 'cash-handover-lines' => [['cash.view'], ['cash.handover']],
            'cash-fund-movements' => [['cash.view'], ['cash.remit'], ['cash.count.approve'], ['cash.handover.resolve']],
            'receivable-cutovers' => [['payments.cutover.manage']], 'report-sales' => [['reports.view', 'sales.view']],
            'report-stock' => [['reports.view', 'stock.view']], 'report-waste' => [['reports.view', 'stock.view']],
            'report-costs' => [['reports.view', 'sales.view', 'stock.view', 'costs.view']], 'report-transfers' => [['reports.view', 'stock.view', 'transfers.view']],
            'report-revenue' => [['reports.view', 'sales.view']], 'report-collections' => [['reports.view', 'payments.view']],
            'report-receivables' => [['reports.view', 'payments.view', 'customers.view']], 'report-refunds' => [['reports.view', 'payments.view']],
            'report-cash' => [['reports.view', 'cash.view']], 'report-handovers' => [['reports.view', 'cash.view']],
            'notifications' => [['notifications.view']], 'notification-preferences' => [['notifications.view']],
            'announcements' => [['identity.manage']], 'notification-status' => [['identity.manage']], 'account' => [[]]];
        $navigation = ['inventory'];
        foreach ($requirements as $key => $alternatives) {
            foreach ($alternatives as $permissions) {
                if ($permissions === [] || $grants->sitesWith($permissions)->isNotEmpty()) {
                    $navigation[] = $key;
                    break;
                }
            }
        }
        foreach ($grants->sites as $site) {
            if (($grants->allows('purchase-plans.view', $site->id) || $grants->allows('purchase-plans.manage', $site->id))
                && ($grants->allows('purchase-plans.view', $site->id) || $grants->allows('goods-receipts.view', $site->id) || $grants->allows('goods-receipts.create', $site->id))) {
                $navigation[] = 'purchase-plans';
                break;
            }
        }
        $this->assertCurrent($actor, $used);

        return ['navigationKeys' => array_values(array_unique($navigation)), 'canAdjustStock' => $used['adjust_site_ids'] !== []];
    }
}
