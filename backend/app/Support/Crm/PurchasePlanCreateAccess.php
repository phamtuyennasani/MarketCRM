<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

/** Match native plan save admission, without a catalog, financial, or staff-role gate. */
final readonly class PurchasePlanCreateAccess
{
    public function __construct(private Access $access) {}

    /** @return array{site_ids:list<string>,cost_site_ids:list<string>,selected_site_id:?string} */
    public function scope(User $actor, ?string $siteId = null): array
    {
        $grants = $this->access->siteAccess($actor, false);
        $sites = $costs = [];
        foreach ($grants->sitesWith(['purchase-plans.manage', 'suppliers.view']) as $site) {
            if (! $site->is_active) {
                continue;
            }
            // In particular, goods-receipts.create retains the native single-site
            // operation rule; it is only one alternative for reading the result.
            $read = false;
            foreach (['purchase-plans.view', 'goods-receipts.view', 'goods-receipts.create'] as $permission) {
                if ($this->access->allows($actor, $permission, $site->id)) {
                    $read = true;
                    break;
                }
            }
            if (! $read) {
                continue;
            }
            $sites[] = (string) $site->id;
            if ($grants->allows('costs.manage', $site->id)) {
                $costs[] = (string) $site->id;
            }
        }
        sort($sites, SORT_STRING);
        sort($costs, SORT_STRING);
        if ($sites === [] || ($siteId !== null && ! in_array($siteId, $sites, true))) {
            throw new AuthorizationException('Bạn không có quyền lập kế hoạch nhập tại sạp đang hoạt động này.');
        }

        return ['site_ids' => $sites, 'cost_site_ids' => $costs, 'selected_site_id' => $siteId];
    }

    /** @param array{site_ids:list<string>,cost_site_ids:list<string>,selected_site_id:?string} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        if ($this->scope($actor, $scope['selected_site_id']) !== $scope) {
            throw new AuthorizationException('Quyền lập kế hoạch hoặc quản lý giá đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** Shell navigation does not require Dashboard or the broader ST002 list admission.
     * @return array<string,mixed>
     */
    public function pagePermissions(User $actor): array
    {
        $used = $this->scope($actor);
        $grants = $this->access->siteAccess($actor, false);
        $requirements = ['dashboard' => [['reports.view', 'sales.view']], 'inventory' => [['stock.view']],
            'sites' => [['identity.manage']], 'users' => [['identity.manage']], 'roles' => [['identity.manage']],
            'products' => [['catalog.view'], ['catalog.manage']], 'reasons' => [['catalog.view'], ['catalog.manage']],
            'suppliers' => [['suppliers.view'], ['suppliers.manage']], 'customers' => [['customers.view'], ['customers.manage']],
            'lots' => [['stock.view']], 'stock-movements' => [['stock.view']], 'lot-costs' => [['costs.view']],
            'opening-balances' => [['stock.view'], ['opening-balances.manage']], 'goods-receipts' => [['goods-receipts.view'], ['goods-receipts.create']],
            'stock-adjustments' => [['stock.view', 'shifts.view']], 'waste-documents' => [['stock.view', 'shifts.view']], 'condition-changes' => [['stock.view', 'shifts.view']],
            'sales' => [['sales.view']], 'returns' => [['sales.view']], 'sale-corrections' => [['sales.view']],
            'return-financial-resolutions' => [['payments.view']], 'refund-obligations' => [['payments.view']],
            'customer-accounts' => [['payments.view', 'customers.view']], 'opening-receivables' => [['receivables.initialize']], 'settlement-corrections' => [['payments.view']],
            'payment-receipts' => [['payments.view'], ['cash.view'], ['cash.remit']],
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
        $navigation = [];
        foreach ($requirements as $key => $alternatives) {
            foreach ($alternatives as $permissions) {
                if ($permissions === [] || $grants->sitesWith($permissions)->isNotEmpty()) {
                    $navigation[] = $key;
                    break;
                }
            }
        }
        // Preserve ST002's own entry intersection, including its native Office role boundary.
        try {
            app(PurchasingAccess::class)->sites($actor);
            $navigation[] = 'purchase-plans';
        } catch (AuthorizationException) {
            // A native plan creator can still use this page independently of ST002.
        }
        $this->assertCurrent($actor, $used);

        return ['navigationKeys' => array_values(array_unique($navigation)), 'siteCount' => count($used['site_ids'])];
    }
}
