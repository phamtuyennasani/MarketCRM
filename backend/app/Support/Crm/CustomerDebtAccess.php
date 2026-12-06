<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

/** Shared identity metadata and financial facts have independent admission rules. */
final readonly class CustomerDebtAccess
{
    public function __construct(private Access $access) {}

    /** @return array{manage:bool,site_ids:list<string>,customer_site_ids:list<string>,debt_site_ids:list<string>,financial:bool,selected_site_id:?string} */
    public function scope(User $actor, ?string $siteId = null): array
    {
        $manage = $this->access->allows($actor, 'customers.manage');
        $grants = $this->access->siteAccess($actor, false);
        $readSites = array_map('strval', $grants->sitesWith(['customers.view'])->modelKeys());
        if (! $manage && $readSites === []) {
            throw new AuthorizationException('Bạn không có quyền xem danh mục khách sỉ.');
        }
        $sites = array_map('strval', $grants->sites->modelKeys());
        abort_if($siteId !== null && ! in_array($siteId, $sites, true), 404);
        $sites = $siteId === null ? $sites : [$siteId];
        $readSites = array_values(array_intersect($sites, $readSites));
        $debtSites = array_values(array_intersect($sites, array_map('strval', $grants->sitesWith(['customers.view', 'payments.view'])->modelKeys())));
        sort($sites, SORT_STRING);
        sort($readSites, SORT_STRING);
        sort($debtSites, SORT_STRING);

        return ['manage' => $manage, 'site_ids' => $sites, 'customer_site_ids' => $readSites,
            'debt_site_ids' => $debtSites, 'financial' => $sites !== [] && $sites === $debtSites, 'selected_site_id' => $siteId];
    }

    /** @param array{manage:bool,site_ids:list<string>,customer_site_ids:list<string>,debt_site_ids:list<string>,financial:bool,selected_site_id:?string} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        $fresh = $this->scope($actor, $scope['selected_site_id']);
        if (($scope['manage'] && ! $fresh['manage']) || array_diff($scope['site_ids'], $fresh['site_ids']) !== []
            || array_diff($scope['customer_site_ids'], $fresh['customer_site_ids']) !== []
            || array_diff($scope['debt_site_ids'], $fresh['debt_site_ids']) !== []
            || ($scope['financial'] && ! $fresh['financial'])) {
            throw new AuthorizationException('Quyền xem khách sỉ hoặc công nợ đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** @return array<string,mixed> */
    public function pagePermissions(User $actor): array
    {
        $customer = $this->scope($actor);
        $grants = $this->access->siteAccess($actor, false);
        $requirements = ['dashboard' => [['reports.view', 'sales.view']], 'inventory' => [['stock.view']],
            'sites' => [['identity.manage']], 'users' => [['identity.manage']], 'roles' => [['identity.manage']],
            'products' => [['catalog.view'], ['catalog.manage']], 'reasons' => [['catalog.view'], ['catalog.manage']],
            'suppliers' => [['suppliers.view'], ['suppliers.manage']], 'lots' => [['stock.view']], 'stock-movements' => [['stock.view']],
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
        $navigation = ['customers'];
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
        $this->assertCurrent($actor, $customer);

        return ['navigationKeys' => array_values(array_unique($navigation)), 'siteCount' => count($customer['site_ids']), 'canManageCustomers' => $customer['manage']];
    }
}
