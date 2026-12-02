<?php

namespace App\Modules\Shifts;

use App\Models\Site;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

final class CalendarLocks
{
    /**
     * Shared by calendar changes and opening actions. The caller owns the outer
     * transaction; every caller locks calendar -> ordered sites -> period/shift.
     *
     * @param  list<string>|null  $siteIds  Null locks every existing site.
     * @return Collection<int, Site>
     */
    public function acquire(?array $siteIds = null): Collection
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Calendar locks require the command transaction.');
        }
        if (! DB::table('calendar_locks')->where('id', 1)->lockForUpdate()->first()) {
            throw new LogicException('Calendar singleton is missing.');
        }

        return Site::query()->when($siteIds !== null, fn ($query) => $query->whereIn('id', $siteIds))
            ->orderBy('id')->lockForUpdate()->get();
    }
}
