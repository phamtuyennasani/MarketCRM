<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\StaffSitePolicy;
use Illuminate\Auth\Access\AuthorizationException;

/** Office list admission intersects its entry permission with the purchasing domain's read policy. */
final readonly class PurchasingAccess
{
    public function __construct(private Access $access, private StaffSitePolicy $staff) {}

    /** @return list<string> */
    public function sites(User $actor, ?string $selected = null): array
    {
        if ($this->staff->requiresSingleSiteForUser($actor)) {
            throw new AuthorizationException('Trang nhập hàng văn phòng dành cho tài khoản quản lý.');
        }
        $scope = $this->access->siteAccess($actor, false);
        $ids = [];
        foreach ($scope->sites as $site) {
            if (($scope->allows('purchase-plans.view', $site->id) || $scope->allows('purchase-plans.manage', $site->id))
                && ($scope->allows('purchase-plans.view', $site->id) || $scope->allows('goods-receipts.view', $site->id)
                    || $scope->allows('goods-receipts.create', $site->id))) {
                $ids[] = (string) $site->id;
            }
        }
        sort($ids, SORT_STRING);
        if ($ids === [] || ($selected !== null && ! in_array($selected, $ids, true))) {
            throw new AuthorizationException('Bạn không có quyền xem kế hoạch nhập tại sạp đã chọn.');
        }

        return $selected === null ? $ids : [$selected];
    }

    /** @param list<string> $sites
     * @return array<string,list<string>>
     */
    public function grants(User $actor, array $sites): array
    {
        $scope = $this->access->siteAccess($actor, false);
        $result = [];
        foreach (['goods-receipts.view', 'suppliers.view', 'purchase-plans.manage', 'goods-receipts.create', 'costs.view', 'costs.manage'] as $permission) {
            $result[$permission] = array_values(array_intersect($sites, array_map('strval', $scope->sitesWith([$permission])->modelKeys())));
        }

        return $result;
    }

    /** @param list<string> $sites
     * @param  array<string,list<string>>  $grants
     */
    public function assertCurrent(User $actor, array $sites, array $grants): void
    {
        if (array_diff($sites, $this->sites($actor)) !== []) {
            throw new AuthorizationException('Quyền xem kế hoạch nhập đã thay đổi. Vui lòng tải lại.');
        }
        $current = $this->grants($actor, $sites);
        foreach ($grants as $permission => $included) {
            if (array_diff($included, $current[$permission]) !== []) {
                throw new AuthorizationException('Quyền xem thông tin phiếu nhập đã thay đổi. Vui lòng tải lại.');
            }
        }
    }

    /** No Dashboard admission is required to compute this page's shell capabilities.
     * @return array<string,mixed>
     */
    public function pagePermissions(User $actor): array
    {
        $sites = $this->sites($actor);
        $scope = $this->access->siteAccess($actor, false);
        $requirements = ['dashboard' => [['reports.view', 'sales.view']], 'inventory' => [['stock.view']],
            'sites' => [['identity.manage']], 'users' => [['identity.manage']], 'roles' => [['identity.manage']],
            'products' => [['catalog.view'], ['catalog.manage']], 'reasons' => [['catalog.view'], ['catalog.manage']],
            'suppliers' => [['suppliers.view'], ['suppliers.manage']], 'customers' => [['customers.view'], ['customers.manage']],
            'lots' => [['stock.view']], 'stock-movements' => [['stock.view']], 'lot-costs' => [['costs.view']],
            'opening-balances' => [['stock.view'], ['opening-balances.manage']],
            'goods-receipts' => [['goods-receipts.view'], ['goods-receipts.create']],
            'stock-adjustments' => [['stock.view', 'shifts.view']], 'waste-documents' => [['stock.view', 'shifts.view']], 'condition-changes' => [['stock.view', 'shifts.view']],
            'sales' => [['sales.view']], 'returns' => [['sales.view']], 'sale-corrections' => [['sales.view']],
            'return-financial-resolutions' => [['payments.view']], 'refund-obligations' => [['payments.view']],
            'customer-accounts' => [['payments.view', 'customers.view']], 'payment-receipts' => [['payments.view']],
            'opening-receivables' => [['receivables.initialize']], 'settlement-corrections' => [['payments.view']],
            'business-periods' => [['periods.manage'], ['shifts.view']], 'shifts' => [['shifts.view']],
            'stock-counts' => [['stock.view', 'shifts.view']],
            'cash-sessions' => [['cash.view']], 'cash-sources' => [['cash.view']], 'cash-counts' => [['cash.view']],
            'cash-handovers' => [['cash.view'], ['cash.handover']], 'cash-handover-lines' => [['cash.view'], ['cash.handover']],
            'cash-fund-movements' => [['cash.view'], ['cash.remit'], ['cash.count.approve'], ['cash.handover.resolve']],
            'receivable-cutovers' => [['payments.cutover.manage']],
            'report-sales' => [['reports.view', 'sales.view']], 'report-stock' => [['reports.view', 'stock.view']], 'report-waste' => [['reports.view', 'stock.view']],
            'report-costs' => [['reports.view', 'sales.view', 'stock.view', 'costs.view']],
            'report-transfers' => [['reports.view', 'stock.view', 'transfers.view']],
            'report-revenue' => [['reports.view', 'sales.view']], 'report-collections' => [['reports.view', 'payments.view']],
            'report-receivables' => [['reports.view', 'payments.view', 'customers.view']], 'report-refunds' => [['reports.view', 'payments.view']],
            'report-cash' => [['reports.view', 'cash.view']], 'report-handovers' => [['reports.view', 'cash.view']],
            'notifications' => [['notifications.view']], 'notification-preferences' => [['notifications.view']],
            'announcements' => [['identity.manage']], 'notification-status' => [['identity.manage']], 'account' => [[]]];
        $navigation = ['purchase-plans'];
        foreach ($requirements as $key => $alternatives) {
            foreach ($alternatives as $permissions) {
                if ($permissions === [] || $scope->sitesWith($permissions)->isNotEmpty()) {
                    $navigation[] = $key;
                    break;
                }
            }
        }
        $canPlan = false;
        $canDirect = false;
        foreach ($scope->sites as $site) {
            if (! in_array($site->id, $sites, true) || ! $site->is_active) {
                continue;
            }
            $manage = $scope->allows('purchase-plans.manage', $site->id);
            $canPlan = $canPlan || ($manage && $scope->allows('suppliers.view', $site->id));
            $canDirect = $canDirect || ($manage && $site->opening_status === 'READY_TO_OPERATE'
                && $scope->allows('goods-receipts.create', $site->id) && $scope->allows('goods-receipts.view', $site->id)
                && $scope->allows('suppliers.view', $site->id));
        }

        return ['navigationKeys' => array_values(array_unique($navigation)), 'siteCount' => count($sites),
            'canCreatePlan' => $canPlan, 'canCreateDirectReceipt' => $canDirect];
    }
}
