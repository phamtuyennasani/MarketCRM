<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Models\OpeningBalance;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

final class InventoryAccess
{
    public function __construct(private Access $access) {}

    public function opening(User $actor, OpeningBalance $document): void
    {
        if ($this->access->allows($actor, 'opening-balances.manage', $document->site_id)
            || ($document->status === 'POSTED' && $this->access->allows($actor, 'stock.view', $document->site_id))) {
            return;
        }
        throw new AuthorizationException('Bạn không có quyền xem chứng từ tồn đầu tại điểm này.');
    }

    public function costs(User $actor, string $siteId): bool
    {
        return $this->access->allows($actor, 'costs.view', $siteId);
    }
}
