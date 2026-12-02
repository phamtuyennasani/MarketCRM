<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Queries;

use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\User;
use App\Modules\Inventory\Resources\CloseReportResource;
use App\Modules\Inventory\StockCountAccess;

final class CloseReportQuery
{
    public function __construct(private StockCountAccess $reads, private ReadSnapshot $snapshot, private CloseReportResource $resource) {}

    /** @return array<string, mixed> */
    public function show(User $actor, string $shiftId): array
    {
        $shift = Shift::query()->findOrFail($shiftId);
        $this->reads->site($actor, $shift->site_id);

        return $this->snapshot->run(fn () => $this->resource->make($actor, ShiftCloseSnapshot::on('mysql_report')->with(['site', 'period', 'closer', 'count.approvedBy'])->where('shift_id', $shiftId)->firstOrFail()));
    }
}
