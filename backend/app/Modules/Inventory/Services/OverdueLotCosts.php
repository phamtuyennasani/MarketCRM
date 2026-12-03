<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Models\Lot;
use App\Models\User;
use App\Modules\Identity\Access;

/** Reminder scope follows posted lot history, including exhausted lots. */
final class OverdueLotCosts
{
    public function __construct(private Access $access, private LotCostAccess $lots, private CostDueDate $dueDates) {}

    /**
     * @param  list<string>|null  $within
     * @return list<string>
     */
    public function siteIds(User $user, ?array $within = null, bool $activeOnly = true): array
    {
        $ids = [];
        foreach ($this->access->sites($user, activeOnly: $activeOnly) as $site) {
            if (($within === null || in_array($site->id, $within, true))
                && $this->access->allows($user, 'notifications.view', $site->id)
                && ($this->access->allows($user, 'costs.view', $site->id) || $this->access->allows($user, 'costs.manage', $site->id))) {
                $ids[] = $site->id;
            }
        }
        sort($ids, SORT_STRING);

        return $ids;
    }

    /** @param list<string>|null $within */
    public function hasOverdue(User $user, ?array $within = null, bool $activeOnly = true): bool
    {
        return $this->lotIds($user, $within, $activeOnly, firstOnly: true) !== [];
    }

    /** @param list<string> $within */
    public function firstOverdueSiteId(User $user, array $within): ?string
    {
        foreach ($this->siteIds($user, $within) as $siteId) {
            if ($this->hasOverdue($user, [$siteId])) {
                return $siteId;
            }
        }

        return null;
    }

    /**
     * @param  list<string>|null  $within
     * @return list<string>
     */
    public function lotIds(User $user, ?array $within = null, bool $activeOnly = true, bool $firstOnly = false): array
    {
        $sites = $this->siteIds($user, $within, $activeOnly);
        if ($sites === []) {
            return [];
        }
        $ids = [];
        foreach (Lot::query()->where('cost_status', 'PENDING')->whereNull('current_cost_version_id')
            ->whereNotNull('cost_due_date')->orderBy('id')->cursor() as $lot) {
            if (! $this->dueDates->isPastDue($lot->cost_due_date?->format('Y-m-d'), $lot->cost_due_timezone)) {
                continue;
            }
            foreach ($sites as $siteId) {
                if ($this->lots->related($lot, $siteId)) {
                    $ids[] = $lot->id;
                    if ($firstOnly) {
                        return $ids;
                    }
                    break;
                }
            }
        }

        return $ids;
    }
}
