<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\GoodsReceipt;
use App\Models\PurchasePlan;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\StaffSitePolicy;
use App\Modules\Purchasing\PurchasingAccess as NativePurchasingAccess;
use Illuminate\Auth\Access\AuthorizationException;

/** Per-document native read admission; optional history, supplier and cost grants stay separate. */
final readonly class PlanDetailAccess
{
    public function __construct(private Access $access, private NativePurchasingAccess $reads, private StaffSitePolicy $staff) {}

    /** @return array{kind:string,document_id:string,site_id:string,supplier:bool,costs:bool,receipts:bool,manage:bool,active:bool,receive:bool,cost_manage:bool} */
    public function scope(User $actor, string $kind, string $id): array
    {
        abort_unless(in_array($kind, ['PLAN', 'RECEIPT'], true), 404);
        $grants = $this->access->siteAccess($actor, false);
        $ids = [];
        foreach ($kind === 'PLAN' ? ['purchase-plans.view', 'goods-receipts.view', 'goods-receipts.create'] : ['goods-receipts.view'] as $permission) {
            $ids = [...$ids, ...array_map('strval', $grants->sitesWith([$permission])->modelKeys())];
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            throw new AuthorizationException('Bạn không có quyền xem chứng từ nhập tại sạp được phân công.');
        }
        $document = $kind === 'PLAN'
            ? PurchasePlan::query()->whereKey($id)->whereIn('site_id', $ids)->with('site')->firstOrFail()
            : GoodsReceipt::query()->whereKey($id)->whereIn('site_id', $ids)->with('site')->firstOrFail();
        $siteId = $document->site_id;
        if ($document instanceof PurchasePlan) {
            $this->reads->plan($actor, $document);
        } else {
            $this->reads->receipt($actor, $document);
        }
        $manage = $this->access->allows($actor, 'purchase-plans.manage', $siteId);
        $receipts = $this->access->allows($actor, 'goods-receipts.view', $siteId);
        $receive = $kind === 'PLAN' && $manage && $receipts && $document->site->is_active
            && $document->site->opening_status === 'READY_TO_OPERATE'
            && ! $this->staff->requiresSingleSiteForUser($actor)
            && $this->access->allows($actor, 'goods-receipts.create', $siteId)
            && ! Shift::query()->where('site_id', $siteId)->where('status', 'COUNTING')->exists();

        return ['kind' => $kind, 'document_id' => $id, 'site_id' => $siteId,
            'supplier' => $this->access->allows($actor, 'suppliers.view', $siteId),
            'costs' => $this->access->allows($actor, 'costs.view', $siteId), 'receipts' => $receipts,
            'manage' => $manage, 'active' => $document->site->is_active, 'receive' => $receive,
            'cost_manage' => $this->access->allows($actor, 'costs.manage', $siteId)];
    }

    /** @param array{kind:string,document_id:string,site_id:string,supplier:bool,costs:bool,receipts:bool,manage:bool,active:bool,receive:bool,cost_manage:bool} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        if ($this->scope($actor, $scope['kind'], $scope['document_id']) !== $scope) {
            throw new AuthorizationException('Quyền xem chứng từ hoặc khả năng xử lý đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** @param array{kind:string,document_id:string,site_id:string,supplier:bool,costs:bool,receipts:bool,manage:bool,active:bool,receive:bool,cost_manage:bool} $scope
     * @return array<string,mixed>
     */
    public function pagePermissions(User $actor, array $scope): array
    {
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
        try {
            app(PurchasingAccess::class)->sites($actor);
            $navigation[] = 'purchase-plans';
        } catch (AuthorizationException) {
            // Native receipt/plan by-id reads do not imply ST002 list admission.
        }
        $this->assertCurrent($actor, $scope);

        return ['navigationKeys' => array_values(array_unique($navigation)),
            'listUrl' => in_array('purchase-plans', $navigation, true) ? '/crm/purchase-plans' : null];
    }
}
