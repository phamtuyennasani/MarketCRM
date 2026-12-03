<?php

namespace Tests\Support\Legacy;

use App\Models\Site;
use App\Modules\Payments\Contracts\ShiftModePolicy;

final class LegacyShiftModePolicy implements ShiftModePolicy
{
    public function modeForLockedSite(Site $site): string
    {
        return 'STOCK_ONLY';
    }
}
