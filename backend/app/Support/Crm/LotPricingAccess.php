<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

/** Mirrors the committed Office lot-cost list admission, without a Dashboard dependency. */
final readonly class LotPricingAccess
{
    public function __construct(private Access $access) {}

    /** @return list<string> */
    public function sites(User $actor, ?string $selected = null): array
    {
        $ids = array_map('strval', $this->access->siteAccess($actor, false)->sitesWith(['costs.view'])->modelKeys());
        sort($ids, SORT_STRING);
        if ($ids === [] || ($selected !== null && ! in_array($selected, $ids, true))) {
            throw new AuthorizationException('Bạn không có quyền xem giá lô tại sạp đã chọn.');
        }

        return $selected === null ? $ids : [$selected];
    }

    /** @param list<string> $sites
     * @return array<string,list<string>>
     */
    public function grants(User $actor, array $sites): array
    {
        $scope = $this->access->siteAccess($actor, false);
        $grants = [];
        foreach (['stock.view', 'suppliers.view', 'costs.manage', 'purchase-plans.manage'] as $permission) {
            $grants[$permission] = array_values(array_intersect($sites, array_map('strval', $scope->sitesWith([$permission])->modelKeys())));
        }

        return $grants;
    }

    /** @param list<string> $sites
     * @param  array<string,list<string>>  $grants
     */
    public function assertCurrent(User $actor, array $sites, array $grants): void
    {
        if (array_diff($sites, $this->sites($actor)) !== []) {
            throw new AuthorizationException('Quyền xem giá lô đã thay đổi. Vui lòng tải lại.');
        }
        $current = $this->grants($actor, $sites);
        foreach ($grants as $permission => $included) {
            if (array_diff($included, $current[$permission]) !== []) {
                throw new AuthorizationException('Quyền xem thông tin lô đã thay đổi. Vui lòng tải lại.');
            }
        }
    }

    /** @return array<string,mixed> */
    public function pagePermissions(User $actor): array
    {
        $sites = $this->sites($actor);
        $scope = $this->access->siteAccess($actor, false);
        $requirements = ['dashboard' => [['reports.view', 'sales.view']], 'inventory' => [['stock.view']],
            'sites' => [['identity.manage']], 'users' => [['identity.manage']], 'roles' => [['identity.manage']],
            'products' => [['catalog.view'], ['catalog.manage']], 'reasons' => [['catalog.view'], ['catalog.manage']],
            'suppliers' => [['suppliers.view'], ['suppliers.manage']], 'customers' => [['customers.view'], ['customers.manage']],
            'lots' => [['stock.view']], 'stock-movements' => [['stock.view']], 'opening-balances' => [['stock.view'], ['opening-balances.manage']],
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
            'receivable-cutovers' => [['payments.cutover.manage']],
            'report-sales' => [['reports.view', 'sales.view']], 'report-stock' => [['reports.view', 'stock.view']], 'report-waste' => [['reports.view', 'stock.view']],
            'report-costs' => [['reports.view', 'sales.view', 'stock.view', 'costs.view']], 'report-transfers' => [['reports.view', 'stock.view', 'transfers.view']],
            'report-revenue' => [['reports.view', 'sales.view']], 'report-collections' => [['reports.view', 'payments.view']],
            'report-receivables' => [['reports.view', 'payments.view', 'customers.view']], 'report-refunds' => [['reports.view', 'payments.view']],
            'report-cash' => [['reports.view', 'cash.view']], 'report-handovers' => [['reports.view', 'cash.view']],
            'notifications' => [['notifications.view']], 'notification-preferences' => [['notifications.view']],
            'announcements' => [['identity.manage']], 'notification-status' => [['identity.manage']], 'account' => [[]]];
        $navigation = ['lot-costs'];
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

        return ['navigationKeys' => array_values(array_unique($navigation)), 'siteCount' => count($sites)];
    }
}
