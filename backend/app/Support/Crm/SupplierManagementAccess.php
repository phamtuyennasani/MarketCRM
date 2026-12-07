<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

/** Suppliers are a shared catalog; an assigned readable site admits a reader, not a supplier-site partition. */
final readonly class SupplierManagementAccess
{
    public function __construct(private Access $access) {}

    /** @return array{manage:bool,read_site_ids:list<string>} */
    public function scope(User $actor): array
    {
        $fresh = User::on('mysql')->whereKey($actor->id)->where('is_active', true)->first();
        if ($fresh === null) {
            throw new AuthorizationException('Tài khoản không còn hoạt động.');
        }
        $manage = $this->access->allows($fresh, 'suppliers.manage');
        $sites = array_map('strval', $this->access->siteAccess($fresh, false)->sitesWith(['suppliers.view'])->modelKeys());
        sort($sites, SORT_STRING);
        if (! $manage && $sites === []) {
            throw new AuthorizationException('Bạn không có quyền xem nhà cung cấp.');
        }

        return ['manage' => $manage, 'read_site_ids' => $sites];
    }

    public function authorize(User $actor): void
    {
        $this->scope($actor);
    }

    public function authorizeWrite(User $actor): void
    {
        if (! $this->scope($actor)['manage']) {
            throw new AuthorizationException('Bạn không có quyền thay đổi nhà cung cấp.');
        }
    }

    /** @param array{manage:bool,read_site_ids:list<string>} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        if ($this->scope($actor) !== $scope) {
            throw new AuthorizationException('Quyền xem nhà cung cấp đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** @return array{navigationKeys:list<string>,siteCount:int,canManageSuppliers:bool} */
    public function pagePermissions(User $actor): array
    {
        $scope = $this->scope($actor);
        $grants = $this->access->siteAccess($actor, false);
        $requirements = [
            'dashboard' => [['reports.view', 'sales.view']], 'inventory' => [['stock.view']],
            'sites' => [['identity.manage']], 'users' => [['identity.manage']], 'roles' => [['identity.manage']],
            'products' => [['catalog.view'], ['catalog.manage']], 'reasons' => [['catalog.view'], ['catalog.manage']],
            'customers' => [['customers.view'], ['customers.manage']], 'lot-costs' => [['costs.view']],
            'stock-movements' => [['stock.view']], 'opening-balances' => [['stock.view'], ['opening-balances.manage']],
            'goods-receipts' => [['goods-receipts.view'], ['goods-receipts.create']],
            'stock-adjustments' => [['stock.view', 'shifts.view']], 'sales' => [['sales.view']],
            'returns' => [['sales.view'], ['payments.view']], 'customer-accounts' => [['customers.view', 'payments.view']],
            'payment-receipts' => [['payments.view'], ['cash.view'], ['cash.remit']],
            'business-periods' => [['periods.manage'], ['shifts.view']], 'cash-sources' => [['cash.view']],
            'cash-counts' => [['cash.view']], 'cash-handovers' => [['cash.view'], ['cash.handover']],
            'cash-fund-movements' => [['cash.view'], ['cash.remit']], 'receivable-cutovers' => [['payments.cutover.manage']],
            'notifications' => [['notifications.view']], 'notification-preferences' => [['notifications.view']],
        ];
        $navigation = ['suppliers', 'account'];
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
        $this->assertCurrent($actor, $scope);

        return ['navigationKeys' => array_values(array_unique($navigation)), 'siteCount' => $grants->sites->count(), 'canManageSuppliers' => $scope['manage']];
    }
}
