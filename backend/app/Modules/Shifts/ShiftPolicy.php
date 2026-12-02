<?php

namespace App\Modules\Shifts;

use App\Models\Shift;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

final class ShiftPolicy
{
    public function __construct(private Access $access, private PeriodPolicy $periods) {}

    public function authorizeView(User $actor, Shift $shift): void
    {
        $this->authorizeSiteView($actor, $shift->site_id);
    }

    public function authorizeSiteView(User $actor, string $siteId): void
    {
        $this->access->authorize($actor, 'shifts.view', $siteId);
    }

    public function authorizeList(User $actor): void
    {
        if ($this->periods->visibleSiteIds($actor) === []) {
            throw new AuthorizationException;
        }
    }

    public function authorizeOpen(User $actor, string $siteId): void
    {
        $this->access->authorize($actor, 'shifts.open', $siteId);
    }
}
