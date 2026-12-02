<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Models\InventoryAdjustment;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockConditionChange;
use App\Models\StockCount;
use App\Models\User;
use App\Models\WasteDocument;
use App\Modules\Identity\Access;

final class StockCountAccess
{
    public function __construct(private Access $access) {}

    public function site(User $actor, string $siteId): void
    {
        $this->access->authorize($actor, 'stock.view', $siteId);
        $this->access->authorize($actor, 'shifts.view', $siteId);
    }

    public function count(User $actor, StockCount $count): void
    {
        $this->site($actor, $count->site_id);
    }

    public function document(User $actor, WasteDocument|StockConditionChange|InventoryAdjustment|ShiftCloseSnapshot $document): void
    {
        $this->site($actor, $document->site_id);
    }
}
