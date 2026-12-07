<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\Shift;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\StaffSitePolicy;
use Illuminate\Auth\Access\AuthorizationException;

/** UI choices respect the direct Office writer; historical result reads do not use this gate. */
final readonly class DirectReceiptCreateAccess
{
    public function __construct(private Access $access, private StaffSitePolicy $staff, private PurchasePlanCreateAccess $navigation) {}

    /** Page admission only: blocked stock readiness is explained by the chooser. */
    public function canEnter(User $actor): bool
    {
        if ($this->staff->requiresSingleSiteForUser($actor)) {
            return false;
        }

        return $this->access->siteAccess($actor)->sitesWith(['purchase-plans.manage', 'goods-receipts.create', 'goods-receipts.view', 'suppliers.view'])->isNotEmpty();
    }

    /** @return array{site_ids:list<string>,ready_site_ids:list<string>,cost_site_ids:list<string>,selected_site_id:?string,states:array<string,array{can_post:bool,blocked_reason:?string}>,image_site_ids:list<string>,image_manage:bool} */
    public function scope(User $actor, ?string $selected = null): array
    {
        if ($this->staff->requiresSingleSiteForUser($actor)) {
            throw new AuthorizationException('Tài khoản nhân viên sạp không được dùng chức năng nhập kho trực tiếp của Admin.');
        }
        $grants = $this->access->siteAccess($actor, false);
        $sites = $ready = $costs = $states = [];
        foreach ($grants->sitesWith(['purchase-plans.manage', 'goods-receipts.create', 'goods-receipts.view', 'suppliers.view']) as $site) {
            if (! $site->is_active) {
                continue;
            }
            $id = (string) $site->id;
            $sites[] = $id;
            $reason = $site->opening_status !== 'READY_TO_OPERATE' ? 'Sạp chưa hoàn tất tồn đầu để sẵn sàng nhập kho.' : null;
            if (Shift::query()->where('site_id', $id)->where('status', 'COUNTING')->exists()) {
                $reason = 'Sạp đang có phiên kiểm kê chưa hoàn tất.';
            }
            $states[$id] = ['can_post' => $reason === null, 'blocked_reason' => $reason];
            if ($reason === null) {
                $ready[] = $id;
            }
            if ($grants->allows('costs.manage', $id)) {
                $costs[] = $id;
            }
        }
        sort($sites, SORT_STRING);
        sort($ready, SORT_STRING);
        sort($costs, SORT_STRING);
        ksort($states, SORT_STRING);
        $imageSites = array_map('strval', $grants->sitesWith(['catalog.view'])->modelKeys());
        sort($imageSites, SORT_STRING);
        if ($sites === [] || ($selected !== null && ! in_array($selected, $sites, true))) {
            throw new AuthorizationException('Bạn không có quyền nhập trực tiếp và xem danh mục nhà cung cấp tại sạp này.');
        }

        return ['site_ids' => $sites, 'ready_site_ids' => $ready, 'cost_site_ids' => $costs,
            'selected_site_id' => $selected, 'states' => $states, 'image_site_ids' => $imageSites,
            'image_manage' => $this->access->allows($actor, 'catalog.manage')];
    }

    /** @param array{site_ids:list<string>,ready_site_ids:list<string>,cost_site_ids:list<string>,selected_site_id:?string,states:array<string,array{can_post:bool,blocked_reason:?string}>,image_site_ids:list<string>,image_manage:bool} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        if ($this->scope($actor, $scope['selected_site_id']) !== $scope) {
            throw new AuthorizationException('Quyền nhập kho hoặc trạng thái sạp đã thay đổi. Vui lòng tải lại.');
        }
    }

    public function receiptRead(User $actor, string $siteId): void
    {
        $this->access->authorize($actor, 'goods-receipts.view', $siteId);
    }

    /** @return array<string,mixed> */
    public function pagePermissions(User $actor): array
    {
        $scope = $this->scope($actor);
        // Every direct UI actor also satisfies ST009's native create/read chooser
        // admission. Reuse its complete navigation map, not Dashboard admission.
        $navigation = $this->navigation->pagePermissions($actor);
        $canList = in_array('purchase-plans', $navigation['navigationKeys'], true);
        $this->assertCurrent($actor, $scope);

        return [...$navigation, 'siteCount' => count($scope['site_ids']), 'canViewList' => $canList,
            'listUrl' => $canList ? '/crm/purchase-plans' : null];
    }
}
