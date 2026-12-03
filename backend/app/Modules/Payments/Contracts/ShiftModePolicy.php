<?php

namespace App\Modules\Payments\Contracts;

use App\Models\Site;

interface ShiftModePolicy
{
    public function modeForLockedSite(Site $site): string;
}
