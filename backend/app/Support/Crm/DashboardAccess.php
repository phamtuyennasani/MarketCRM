<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\SiteAccess;
use App\Modules\Identity\StaffSitePolicy;
use Illuminate\Auth\Access\AuthorizationException;

/** Explicit ST-001 admission; no dependency on unaccepted CRM screens. */
final readonly class DashboardAccess
{
    public function __construct(private Access $access, private StaffSitePolicy $staffPolicy) {}

    /** @return list<string> */
    public function sites(User $actor, ?string $site = null): array
    {
        $ids = array_map('strval', $this->access->siteAccess($actor, false)->sitesWith(['reports.view', 'sales.view'])->modelKeys());
        if ($ids === [] || ($site !== null && ! in_array($site, $ids, true))) {
            throw new AuthorizationException('Bạn không có quyền xem Dashboard tại sạp đã chọn.');
        }
        sort($ids, SORT_STRING);

        return $site === null ? $ids : [$site];
    }

    /** Each section is complete over the selected sites or unavailable, never a partial total.
     * @param  list<string>  $sites
     * @return array<string,bool>
     */
    public function sections(User $actor, array $sites): array
    {
        $scope = $this->access->siteAccess($actor, false);
        $all = fn (array $any): bool => collect($sites)->every(fn (string $id): bool => collect($any)->contains(fn (string $p): bool => $scope->allows($p, $id)));

        return ['payments' => $all(['payments.view']), 'stock' => $all(['stock.view']),
            'costs' => $all(['costs.view']), 'shifts' => $all(['shifts.view']),
            'stock_reviews' => $all(['stock.view']) && $all(['shifts.view']),
            'cash_reviews' => $all(['cash.view']),
            'catalog' => $all(['catalog.view', 'catalog.manage']),
            // Refund recipient identity follows RefundQuery, which requires view even for catalog managers.
            'customers' => $all(['customers.view'])];
    }

    /** Recheck current grants after the consistent data snapshot, before returning any section.
     * @param  list<string>  $sites
     * @param  array<string,bool>  $sections
     */
    public function assertCurrent(User $actor, array $sites, array $sections): void
    {
        $current = $this->sites($actor);
        if (array_diff($sites, $current) !== []) {
            throw new AuthorizationException('Quyền xem Dashboard đã thay đổi. Vui lòng tải lại.');
        }
        $fresh = $this->sections($actor, $sites);
        foreach ($sections as $key => $included) {
            if ($included && ! $fresh[$key]) {
                throw new AuthorizationException('Quyền xem dữ liệu Dashboard đã thay đổi. Vui lòng tải lại.');
            }
        }
    }

    /** @return array<string,mixed> */
    public function pagePermissions(User $actor): array
    {
        $scope = $this->access->siteAccess($actor, false);
        $requirements = [
            'sites' => [['identity.manage']], 'users' => [['identity.manage']], 'roles' => [['identity.manage']],
            'products' => [['catalog.view'], ['catalog.manage']], 'reasons' => [['catalog.view'], ['catalog.manage']],
            'suppliers' => [['suppliers.view'], ['suppliers.manage']], 'customers' => [['customers.view'], ['customers.manage']],
            'lots' => [['stock.view']], 'stock-movements' => [['stock.view']], 'inventory' => [['stock.view']],
            'opening-balances' => [['stock.view'], ['opening-balances.manage']],
            'purchase-plans' => [['purchase-plans.view'], ['purchase-plans.manage']],
            'goods-receipts' => [['goods-receipts.view'], ['goods-receipts.create']], 'lot-costs' => [['costs.view']],
            'stock-adjustments' => [['stock.view', 'shifts.view']], 'waste-documents' => [['stock.view', 'shifts.view']], 'condition-changes' => [['stock.view', 'shifts.view']],
            'sales' => [['sales.view']], 'returns' => [['sales.view']], 'sale-corrections' => [['sales.view']],
            'return-financial-resolutions' => [['payments.view']], 'refund-obligations' => [['payments.view']],
            'customer-accounts' => [['payments.view', 'customers.view']], 'opening-receivables' => [['receivables.initialize']],
            'payment-receipts' => [['payments.view']], 'settlement-corrections' => [['payments.view']],
            'business-periods' => [['periods.manage'], ['shifts.view']], 'shifts' => [['shifts.view']],
            'stock-counts' => [['stock.view', 'shifts.view']],
            'cash-sessions' => [['cash.view']], 'cash-sources' => [['cash.view']], 'cash-counts' => [['cash.view']],
            'cash-handovers' => [['cash.view'], ['cash.handover']],
            'cash-handover-lines' => [['cash.view'], ['cash.handover']],
            'cash-fund-movements' => [['cash.view'], ['cash.remit'], ['cash.count.approve'], ['cash.handover.resolve']],
            'receivable-cutovers' => [['payments.cutover.manage']],
            'dashboard' => [['reports.view', 'sales.view']], 'report-sales' => [['reports.view', 'sales.view']],
            'report-stock' => [['reports.view', 'stock.view']], 'report-waste' => [['reports.view', 'stock.view']],
            'report-costs' => [['reports.view', 'sales.view', 'stock.view', 'costs.view']],
            'report-transfers' => [['reports.view', 'stock.view', 'transfers.view']],
            'report-revenue' => [['reports.view', 'sales.view']], 'report-collections' => [['reports.view', 'payments.view']],
            'report-receivables' => [['reports.view', 'payments.view', 'customers.view']],
            'report-refunds' => [['reports.view', 'payments.view']], 'report-cash' => [['reports.view', 'cash.view']],
            'report-handovers' => [['reports.view', 'cash.view']], 'notifications' => [['notifications.view']],
            'notification-preferences' => [['notifications.view']], 'announcements' => [['identity.manage']],
            'notification-status' => [['identity.manage']], 'account' => [[]],
        ];
        $navigation = [];
        foreach ($requirements as $key => $alternatives) {
            foreach ($alternatives as $permissions) {
                if ($this->someSite($scope, $permissions)) {
                    $navigation[] = $key;
                    break;
                }
            }
        }

        return ['dashboardNavigation' => $navigation, 'dashboardSiteCount' => count($this->sites($actor)),
            'canViewStock' => $this->someSite($scope, ['stock.view']),
            'canCreatePlan' => $this->someSite($scope, ['purchase-plans.manage']),
            'canCreateDirectReceipt' => ! $this->staffPolicy->requiresSingleSiteForUser($actor)
                && $this->someSite($scope, ['goods-receipts.create', 'purchase-plans.manage'])];
    }

    /** @param list<string> $requirements */
    private function someSite(SiteAccess $scope, array $requirements): bool
    {
        return $requirements === [] || $scope->sitesWith($requirements)->isNotEmpty();
    }
}
