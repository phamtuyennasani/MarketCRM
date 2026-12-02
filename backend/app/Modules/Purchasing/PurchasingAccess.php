<?php

declare(strict_types=1);

namespace App\Modules\Purchasing;

use App\Models\GoodsReceipt;
use App\Models\PurchasePlan;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

final class PurchasingAccess
{
    public function __construct(private Access $access) {}

    public function plan(User $actor, PurchasePlan $plan): void
    {
        $this->planSite($actor, $plan->site_id);
    }

    public function receipt(User $actor, GoodsReceipt $receipt): void
    {
        $this->access->authorize($actor, 'goods-receipts.view', $receipt->site_id);
    }

    public function planSite(User $actor, string $siteId): void
    {
        foreach (['purchase-plans.view', 'goods-receipts.view', 'goods-receipts.create'] as $permission) {
            if ($this->access->allows($actor, $permission, $siteId)) {
                return;
            }
        }
        throw new AuthorizationException('Bạn không có quyền xem phiếu nhập tại điểm này.');
    }
}
