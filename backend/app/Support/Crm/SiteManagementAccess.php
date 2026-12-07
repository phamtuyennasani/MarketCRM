<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

/** Identity administration is global; opening-draft access remains independently site-scoped. */
final readonly class SiteManagementAccess
{
    public function __construct(private Access $access) {}

    public function authorize(User $actor): void
    {
        $fresh = User::on('mysql')->whereKey($actor->id)->where('is_active', true)->first();
        if ($fresh === null) {
            throw new AuthorizationException('Tài khoản không còn hoạt động.');
        }
        $this->access->authorize($fresh, 'identity.manage');
    }

    /** @return array{opening_site_ids:list<string>} */
    public function scope(User $actor): array
    {
        $this->authorize($actor);
        $ids = array_map('strval', $this->access->siteAccess($actor, activeOnly: false)
            ->sitesWith(['opening-balances.manage'])->modelKeys());
        sort($ids, SORT_STRING);

        return ['opening_site_ids' => $ids];
    }

    /** @param array{opening_site_ids:list<string>} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        if ($this->scope($actor) !== $scope) {
            throw new AuthorizationException('Quyền xem hồ sơ tồn đầu đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** @return array{navigationKeys:list<string>,siteCount:int} */
    public function pagePermissions(User $actor): array
    {
        $scope = $this->scope($actor);
        $grants = $this->access->siteAccess($actor, activeOnly: false);
        $navigation = ['sites', 'users', 'roles', 'account'];
        $requirements = ['dashboard' => [['reports.view', 'sales.view']], 'inventory' => [['stock.view']],
            'products' => [['catalog.view'], ['catalog.manage']], 'reasons' => [['catalog.view'], ['catalog.manage']],
            'suppliers' => [['suppliers.view'], ['suppliers.manage']], 'customers' => [['customers.view'], ['customers.manage']],
            'lot-costs' => [['costs.view']], 'stock-movements' => [['stock.view']], 'opening-balances' => [['stock.view'], ['opening-balances.manage']],
            'goods-receipts' => [['goods-receipts.view'], ['goods-receipts.create']],
            'business-periods' => [['periods.manage'], ['shifts.view']], 'sales' => [['sales.view']],
            'payment-receipts' => [['payments.view'], ['cash.view'], ['cash.remit']], 'returns' => [['sales.view'], ['payments.view']],
            'customer-accounts' => [['customers.view', 'payments.view']], 'cash-sources' => [['cash.view']],
            'cash-counts' => [['cash.view']], 'cash-handovers' => [['cash.view'], ['cash.handover']],
            'cash-fund-movements' => [['cash.view'], ['cash.remit']], 'receivable-cutovers' => [['payments.cutover.manage']],
            'notifications' => [['notifications.view']], 'notification-preferences' => [['notifications.view']]];
        foreach ($requirements as $key => $alternatives) {
            foreach ($alternatives as $permissions) {
                $global = true;
                foreach ($permissions as $permission) {
                    $global = $global && $this->access->allows($actor, $permission);
                }
                if ($global || $grants->sitesWith($permissions)->isNotEmpty()) {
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
        $count = Site::on('mysql')->count();
        $this->assertCurrent($actor, $scope);

        return ['navigationKeys' => array_values(array_unique($navigation)), 'siteCount' => $count];
    }
}
