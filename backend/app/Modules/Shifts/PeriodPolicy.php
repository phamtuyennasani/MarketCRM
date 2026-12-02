<?php

namespace App\Modules\Shifts;

use App\Models\BusinessPeriod;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

final class PeriodPolicy
{
    public function __construct(private Access $access) {}

    public function manages(User $actor): bool
    {
        return $this->access->allows($actor, 'periods.manage');
    }

    public function authorizeManage(User $actor): void
    {
        $this->access->authorize($actor, 'periods.manage');
    }

    /** @return list<string> */
    public function visibleSiteIds(User $actor): array
    {
        $ids = [];
        foreach ($this->access->sites($actor, false) as $site) {
            if ($this->access->allows($actor, 'shifts.view', $site->id)) {
                $ids[] = $site->id;
            }
        }

        return $ids;
    }

    public function authorizeList(User $actor): void
    {
        if (! $this->manages($actor) && $this->visibleSiteIds($actor) === []) {
            throw new AuthorizationException;
        }
    }

    public function authorizeView(User $actor, BusinessPeriod $period): void
    {
        if (! $this->manages($actor) && ! $period->participants()->whereIn('site_id', $this->visibleSiteIds($actor))->exists()) {
            throw new AuthorizationException;
        }
    }
}
