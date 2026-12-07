<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Physical return history and financial history have independent, per-site read scopes. */
final readonly class ReturnReviewAccess
{
    public function __construct(private Access $access) {}

    /** @return array{all_site_ids:list<string>,site_ids:list<string>,sales_site_ids:list<string>,payment_site_ids:list<string>,customer_site_ids:list<string>,cash_site_ids:list<string>,selected_site_id:?string} */
    public function scope(User $actor, ?string $siteId = null): array
    {
        $grants = $this->access->siteAccess($actor, activeOnly: false);
        $permissions = ['sales_site_ids' => 'sales.view', 'payment_site_ids' => 'payments.view',
            'customer_site_ids' => 'customers.view', 'cash_site_ids' => 'cash.view'];
        $all = [];
        foreach (['sales.view', 'payments.view'] as $permission) {
            $all = [...$all, ...array_map('strval', $grants->sitesWith([$permission])->modelKeys())];
        }
        $all = array_values(array_unique($all));
        sort($all, SORT_STRING);
        if ($all === []) {
            throw new AuthorizationException('Bạn không có quyền xem trả hàng hoặc tài chính trả hàng tại sạp được phân công.');
        }
        abort_if($siteId !== null && ! in_array($siteId, $all, true), 404);
        $ids = $siteId === null ? $all : [$siteId];
        $result = ['all_site_ids' => $all, 'site_ids' => $ids];
        foreach ($permissions as $key => $permission) {
            $result[$key] = array_values(array_intersect($ids, array_map('strval', $grants->sitesWith([$permission])->modelKeys())));
            sort($result[$key], SORT_STRING);
        }

        return [...$result, 'selected_site_id' => $siteId];
    }

    /** @param array{all_site_ids:list<string>,site_ids:list<string>,sales_site_ids:list<string>,payment_site_ids:list<string>,customer_site_ids:list<string>,cash_site_ids:list<string>,selected_site_id:?string} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        try {
            $fresh = $this->scope($actor, $scope['selected_site_id']);
        } catch (NotFoundHttpException) {
            throw new AuthorizationException('Quyền xem trả hàng tại sạp đã thay đổi. Vui lòng tải lại.');
        }
        if ($fresh !== $scope) {
            throw new AuthorizationException('Quyền xem trả hàng, khách hoặc tài chính đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** @return array<string,mixed> */
    public function pagePermissions(User $actor): array
    {
        $scope = $this->scope($actor);
        $grants = $this->access->siteAccess($actor, activeOnly: false);
        $requirements = ['dashboard' => [['reports.view', 'sales.view']], 'inventory' => [['stock.view']],
            'sites' => [['identity.manage']], 'users' => [['identity.manage']], 'roles' => [['identity.manage']],
            'products' => [['catalog.view'], ['catalog.manage']], 'reasons' => [['catalog.view'], ['catalog.manage']],
            'suppliers' => [['suppliers.view'], ['suppliers.manage']], 'customers' => [['customers.view'], ['customers.manage']],
            'lot-costs' => [['costs.view']], 'stock-movements' => [['stock.view']], 'opening-balances' => [['stock.view'], ['opening-balances.manage']],
            'goods-receipts' => [['goods-receipts.view'], ['goods-receipts.create']],
            'business-periods' => [['periods.manage'], ['shifts.view']], 'sales' => [['sales.view']],
            'payment-receipts' => [['payments.view'], ['cash.view'], ['cash.remit']],
            'customer-accounts' => [['customers.view', 'payments.view']], 'cash-sources' => [['cash.view']],
            'cash-counts' => [['cash.view']], 'cash-handovers' => [['cash.view'], ['cash.handover']],
            'cash-fund-movements' => [['cash.view'], ['cash.remit']], 'receivable-cutovers' => [['payments.cutover.manage']],
            'notifications' => [['notifications.view']], 'notification-preferences' => [['notifications.view']], 'account' => [[]]];
        $navigation = ['returns'];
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
        $this->assertCurrent($actor, $scope);

        return ['navigationKeys' => array_values(array_unique($navigation)), 'siteCount' => count($scope['all_site_ids'])];
    }
}
