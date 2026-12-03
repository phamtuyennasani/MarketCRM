<?php

namespace App\Modules\Payments;

use App\Models\Site;
use App\Modules\Payments\Contracts\ShiftModePolicy;

final class StockOnlyShiftModePolicy implements ShiftModePolicy
{
    public function modeForLockedSite(Site $site): string
    {
        return 'STOCK_ONLY';
    }
}
