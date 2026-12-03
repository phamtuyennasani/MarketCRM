<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Models\Lot;
use App\Models\StockMovement;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

final class LotCostAccess
{
    public function __construct(private Access $access) {}

    public function related(Lot $lot, string $siteId, string $connection = 'mysql'): bool
    {
        if ($lot->origin_type === 'OPENING' && $lot->openingBalance()->where('site_id', $siteId)->where('status', 'POSTED')->exists()) {
            return true;
        }
        if ($lot->origin_type === 'SUPPLIER_RECEIPT' && $lot->originReceiptLine()->whereHas('receipt', fn ($query) => $query->where('site_id', $siteId)->where('status', 'POSTED'))->exists()) {
            return true;
        }

        return StockMovement::on($connection)->where('lot_id', $lot->id)->where('site_id', $siteId)->exists();
    }

    public function view(User $actor, Lot $lot, string $siteId, string $connection = 'mysql'): void
    {
        $this->access->authorize($actor, 'costs.view', $siteId);
        if (! $this->related($lot, $siteId, $connection)) {
            throw new AuthorizationException('Lô không có nguồn hoặc lịch sử tại điểm được xem giá.');
        }
    }

    public function manage(User $actor, Lot $lot, string $siteId, string $connection = 'mysql'): void
    {
        $this->access->authorize($actor, 'costs.manage', $siteId);
        if (! $this->related($lot, $siteId, $connection)) {
            throw new AuthorizationException('Lô không có nguồn hoặc lịch sử tại điểm được quản lý giá.');
        }
    }

    public function result(User $actor, Lot $lot, string $siteId): void
    {
        if ((! $this->access->allows($actor, 'costs.view', $siteId) && ! $this->access->allows($actor, 'costs.manage', $siteId)) || ! $this->related($lot, $siteId)) {
            throw new AuthorizationException('Bạn không còn quyền đọc kết quả chốt giá này.');
        }
    }
}
