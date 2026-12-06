<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

/** Each section uses its own assigned-site read grants, never another section's financial permission. */
final readonly class CashReviewAccess
{
    public function __construct(private Access $access) {}

    /** @return array{site_ids:list<string>,payment_site_ids:list<string>,cash_site_ids:list<string>,remit_site_ids:list<string>,customer_site_ids:list<string>,sale_site_ids:list<string>,count_approve_site_ids:list<string>,selected_site_id:?string} */
    public function scope(User $actor, ?string $siteId = null): array
    {
        $grants = $this->access->siteAccess($actor, false);
        $requirements = ['payment_site_ids' => ['payments.view'], 'cash_site_ids' => ['cash.view'], 'remit_site_ids' => ['cash.remit'],
            'customer_site_ids' => ['payments.view', 'customers.view'], 'sale_site_ids' => ['payments.view', 'sales.view'],
            'count_approve_site_ids' => ['cash.view', 'cash.count.approve']];
        $sets = [];
        foreach ($requirements as $key => $permissions) {
            $sets[$key] = array_map('strval', $grants->sitesWith($permissions)->modelKeys());
            if ($key === 'remit_site_ids') {
                // Related-document read admission uses the native stall-operation
                // policy too: a misassigned staff account cannot gain it from a UI grant list.
                $sets[$key] = array_values(array_filter($sets[$key], fn (string $id): bool => $this->access->allows($actor, 'cash.remit', $id)));
            }
            sort($sets[$key], SORT_STRING);
        }
        $sites = array_values(array_unique([...$sets['payment_site_ids'], ...$sets['cash_site_ids'], ...$sets['remit_site_ids']]));
        sort($sites, SORT_STRING);
        if ($sites === []) {
            throw new AuthorizationException('Bạn không có quyền xem phiếu thu, kiểm quỹ hoặc phiếu nộp tiền trong phạm vi này.');
        }
        abort_if($siteId !== null && ! in_array($siteId, $sites, true), 404);
        if ($siteId !== null) {
            $sites = [$siteId];
            foreach ($sets as $key => $values) {
                $sets[$key] = array_values(array_intersect($sites, $values));
            }
        }

        return ['site_ids' => $sites, ...$sets, 'selected_site_id' => $siteId];
    }

    /** @param array{site_ids:list<string>,payment_site_ids:list<string>,cash_site_ids:list<string>,remit_site_ids:list<string>,customer_site_ids:list<string>,sale_site_ids:list<string>,count_approve_site_ids:list<string>,selected_site_id:?string} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        if ($this->scope($actor, $scope['selected_site_id']) !== $scope) {
            throw new AuthorizationException('Quyền xem hoặc xử lý quỹ đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** @return array<string,mixed> */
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
        $navigation = ['payment-receipts'];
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
        $this->assertCurrent($actor, $used);

        return ['navigationKeys' => array_values(array_unique($navigation)), 'siteCount' => count($used['site_ids'])];
    }
}
