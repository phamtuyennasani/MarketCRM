<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

/** Historical stock documents have no Admin, active-site or shift-view admission gate. */
final readonly class StockAdjustmentHistoryAccess
{
    public function __construct(private Access $access, private InventoryStockAccess $navigation) {}

    /** @return array{all_site_ids:list<string>,site_ids:list<string>,selected_site_id:?string} */
    public function scope(User $actor, ?string $siteId = null): array
    {
        $ids = array_map('strval', $this->access->siteAccess($actor, activeOnly: false)->sitesWith(['stock.view'])->modelKeys());
        sort($ids, SORT_STRING);
        if ($ids === []) {
            throw new AuthorizationException('Bạn không có quyền xem lịch sử tồn kho tại sạp được phân công.');
        }
        abort_if($siteId !== null && ! in_array($siteId, $ids, true), 404);

        return ['all_site_ids' => $ids, 'site_ids' => $siteId === null ? $ids : [$siteId], 'selected_site_id' => $siteId];
    }

    /** @param array{all_site_ids:list<string>,site_ids:list<string>,selected_site_id:?string} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        $current = $this->scope($actor);
        $selected = $scope['selected_site_id'];
        if ($selected !== null && ! in_array($selected, $current['all_site_ids'], true)) {
            throw new AuthorizationException('Quyền xem lịch sử tồn kho đã thay đổi. Vui lòng tải lại.');
        }
        $current['selected_site_id'] = $selected;
        $current['site_ids'] = $selected === null ? $current['all_site_ids'] : [$selected];
        if ($current !== $scope) {
            throw new AuthorizationException('Quyền xem lịch sử tồn kho đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** @return array<string,mixed> */
    public function pagePermissions(User $actor): array
    {
        $used = $this->scope($actor);
        $page = $this->navigation->pagePermissions($actor);
        $page['navigationKeys'] = array_values(array_unique([...$page['navigationKeys'], 'stock-movements']));
        $this->assertCurrent($actor, $used);

        return [...$page, 'siteCount' => count($used['all_site_ids'])];
    }
}
