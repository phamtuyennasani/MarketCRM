<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

/** The calendar policy is global management OR assigned shift reads, without Dashboard admission. */
final readonly class BusinessPeriodsAccess
{
    public function __construct(private Access $access) {}

    /** @return array{manage:bool,site_ids:list<string>} */
    public function scope(User $actor): array
    {
        $manage = $this->access->allows($actor, 'periods.manage');
        $ids = array_map('strval', $this->access->siteAccess($actor, false)->sitesWith(['shifts.view'])->modelKeys());
        sort($ids, SORT_STRING);
        if (! $manage && $ids === []) {
            throw new AuthorizationException('Bạn không có quyền xem kỳ vận hành.');
        }

        return ['manage' => $manage, 'site_ids' => $ids];
    }

    /** @param array{manage:bool,site_ids:list<string>} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        $fresh = $this->scope($actor);
        if (($scope['manage'] && ! $fresh['manage']) || array_diff($scope['site_ids'], $fresh['site_ids']) !== []) {
            throw new AuthorizationException('Quyền xem kỳ vận hành đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** The shell uses current grants independently of admission to other CRM pages.
     * @return array<string,mixed>
     */
    public function pagePermissions(User $actor): array
    {
        $calendar = $this->scope($actor);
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
            'shifts' => [['shifts.view']], 'stock-counts' => [['stock.view', 'shifts.view']],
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
        $navigation = ['business-periods'];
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
        $this->assertCurrent($actor, $calendar);

        return ['navigationKeys' => array_values(array_unique($navigation)), 'siteCount' => $scope->sites->count(),
            'canManagePeriods' => $calendar['manage']];
    }
}
