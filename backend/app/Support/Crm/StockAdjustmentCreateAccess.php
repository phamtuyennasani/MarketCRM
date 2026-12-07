<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\Shift;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\StaffSitePolicy;
use Illuminate\Auth\Access\AuthorizationException;

/** UI admission mirrors the Admin writer; historical recovery needs stock.view only. */
final readonly class StockAdjustmentCreateAccess
{
    public function __construct(private Access $access, private StaffSitePolicy $staff, private InventoryStockAccess $navigation) {}

    /** Blocked readiness is explained on the page, rather than hidden from its chooser. */
    public function canEnter(User $actor): bool
    {
        return ! $this->staff->requiresSingleSiteForUser($actor)
            && $this->access->siteAccess($actor)->sitesWith(['inventory.adjust', 'stock.view'])->isNotEmpty();
    }

    /** @return array{site_ids:list<string>,ready_site_ids:list<string>,selected_site_id:?string,states:array<string,array{can_post:bool,blocked_reason:?string,block_code:?string}>} */
    public function scope(User $actor, ?string $siteId = null): array
    {
        if ($this->staff->requiresSingleSiteForUser($actor)) {
            throw new AuthorizationException('Tài khoản nhân viên sạp không được lập chứng từ điều chỉnh tồn quản trị.');
        }
        $grants = $this->access->siteAccess($actor, false);
        $sites = $grants->sitesWith(['inventory.adjust', 'stock.view'])->filter(static fn ($site): bool => (bool) $site->is_active);
        $ids = array_map('strval', $sites->modelKeys());
        sort($ids, SORT_STRING);
        if ($ids === [] || ($siteId !== null && ! in_array($siteId, $ids, true))) {
            throw new AuthorizationException('Bạn không có quyền điều chỉnh và xem tồn kho tại sạp đang hoạt động này.');
        }
        $counting = Shift::query()->whereIn('site_id', $ids)->where('status', 'COUNTING')->distinct()->pluck('site_id')->all();
        $ready = $states = [];
        foreach ($sites as $site) {
            $code = in_array($site->id, $counting, true) ? 'COUNTING' : ($site->opening_status !== 'READY_TO_OPERATE' ? 'NOT_READY' : null);
            $states[$site->id] = ['can_post' => $code === null, 'blocked_reason' => match ($code) {
                'COUNTING' => 'Sạp đang có phiên kiểm kê chưa hoàn tất.',
                'NOT_READY' => 'Sạp chưa hoàn tất tồn đầu để sẵn sàng điều chỉnh tồn.',
                default => null,
            }, 'block_code' => $code];
            if ($code === null) {
                $ready[] = (string) $site->id;
            }
        }
        sort($ready, SORT_STRING);
        ksort($states, SORT_STRING);

        return ['site_ids' => $ids, 'ready_site_ids' => $ready, 'selected_site_id' => $siteId, 'states' => $states];
    }

    /** @param array{site_ids:list<string>,ready_site_ids:list<string>,selected_site_id:?string,states:array<string,array{can_post:bool,blocked_reason:?string,block_code:?string}>} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        if ($this->scope($actor, $scope['selected_site_id']) !== $scope) {
            throw new AuthorizationException('Quyền điều chỉnh hoặc trạng thái sạp đã thay đổi. Vui lòng tải lại.');
        }
    }

    public function readResult(User $actor, string $siteId): void
    {
        $this->access->authorize($actor, 'stock.view', $siteId);
    }

    /** @return array<string,mixed> */
    public function pagePermissions(User $actor): array
    {
        $scope = $this->scope($actor);
        $permissions = $this->navigation->pagePermissions($actor);
        // Unlike count/waste tooling, independent Admin adjustment does not
        // require shifts.view. Do not inherit that older navigation condition.
        $permissions['navigationKeys'] = array_values(array_unique([...$permissions['navigationKeys'], 'stock-adjustments']));
        $this->assertCurrent($actor, $scope);

        return [...$permissions, 'siteCount' => count($scope['site_ids']), 'inventoryUrl' => '/crm/inventory'];
    }
}
