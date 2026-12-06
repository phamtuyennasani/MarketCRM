<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\SiteAccess;
use Illuminate\Auth\Access\AuthorizationException;

/** Products are a shared catalog; site assignment scopes activity quantities, not product membership. */
final readonly class ProductCatalogAccess
{
    public function __construct(private Access $access) {}

    /** @return array{manage:bool,site_ids:list<string>,catalog_site_ids:list<string>,metrics:array{received:bool,sold:bool,waste:bool}} */
    public function scope(User $actor): array
    {
        $manage = $this->access->allows($actor, 'catalog.manage');
        $grants = $this->access->siteAccess($actor, false);
        $catalogSites = array_map('strval', $grants->sitesWith(['catalog.view'])->modelKeys());
        if (! $manage && $catalogSites === []) {
            throw new AuthorizationException('Bạn không có quyền xem danh mục sản phẩm.');
        }
        $sites = array_map('strval', $grants->sites->modelKeys());
        sort($sites, SORT_STRING);
        sort($catalogSites, SORT_STRING);

        return ['manage' => $manage, 'site_ids' => $sites, 'catalog_site_ids' => $catalogSites,
            'metrics' => ['received' => $this->covered($grants, $sites, ['goods-receipts.view']),
                'sold' => $this->covered($grants, $sites, ['sales.view']), 'waste' => $this->covered($grants, $sites, ['stock.view', 'shifts.view'])]];
    }

    /** @param array{manage:bool,site_ids:list<string>,catalog_site_ids:list<string>,metrics:array{received:bool,sold:bool,waste:bool}} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        $fresh = $this->scope($actor);
        if (($scope['manage'] && ! $fresh['manage']) || array_diff($scope['site_ids'], $fresh['site_ids']) !== []
            || array_diff($scope['catalog_site_ids'], $fresh['catalog_site_ids']) !== []) {
            throw new AuthorizationException('Quyền xem sản phẩm đã thay đổi. Vui lòng tải lại.');
        }
        foreach ($scope['metrics'] as $metric => $used) {
            if ($used && ! $fresh['metrics'][$metric]) {
                throw new AuthorizationException('Quyền xem số liệu sản phẩm đã thay đổi. Vui lòng tải lại.');
            }
        }
    }

    /** @return array<string,mixed> */
    public function pagePermissions(User $actor): array
    {
        $catalog = $this->scope($actor);
        $scope = $this->access->siteAccess($actor, false);
        $requirements = ['dashboard' => [['reports.view', 'sales.view']], 'inventory' => [['stock.view']],
            'sites' => [['identity.manage']], 'users' => [['identity.manage']], 'roles' => [['identity.manage']],
            'reasons' => [['catalog.view'], ['catalog.manage']], 'suppliers' => [['suppliers.view'], ['suppliers.manage']],
            'customers' => [['customers.view'], ['customers.manage']], 'lots' => [['stock.view']], 'stock-movements' => [['stock.view']],
            'lot-costs' => [['costs.view']], 'opening-balances' => [['stock.view'], ['opening-balances.manage']],
            'goods-receipts' => [['goods-receipts.view'], ['goods-receipts.create']],
            'stock-adjustments' => [['stock.view', 'shifts.view']], 'waste-documents' => [['stock.view', 'shifts.view']], 'condition-changes' => [['stock.view', 'shifts.view']],
            'sales' => [['sales.view']], 'returns' => [['sales.view']], 'sale-corrections' => [['sales.view']],
            'return-financial-resolutions' => [['payments.view']], 'refund-obligations' => [['payments.view']],
            'customer-accounts' => [['payments.view', 'customers.view']], 'payment-receipts' => [['payments.view']],
            'opening-receivables' => [['receivables.initialize']], 'settlement-corrections' => [['payments.view']],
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
        $navigation = ['products'];
        foreach ($requirements as $key => $alternatives) {
            foreach ($alternatives as $permissions) {
                if ($permissions === [] || $scope->sitesWith($permissions)->isNotEmpty()) {
                    $navigation[] = $key;
                    break;
                }
            }
        }
        foreach ($scope->sites as $site) {
            if (($scope->allows('purchase-plans.view', $site->id) || $scope->allows('purchase-plans.manage', $site->id))
                && ($scope->allows('purchase-plans.view', $site->id) || $scope->allows('goods-receipts.view', $site->id) || $scope->allows('goods-receipts.create', $site->id))) {
                $navigation[] = 'purchase-plans';
                break;
            }
        }
        $this->assertCurrent($actor, $catalog);

        return ['navigationKeys' => array_values(array_unique($navigation)), 'siteCount' => count($catalog['site_ids']), 'canManageProducts' => $catalog['manage']];
    }

    /** @param list<string> $sites
     * @param  list<string>  $permissions
     */
    private function covered(SiteAccess $grants, array $sites, array $permissions): bool
    {
        return $sites !== [] && array_diff($sites, array_map('strval', $grants->sitesWith($permissions)->modelKeys())) === [];
    }
}
