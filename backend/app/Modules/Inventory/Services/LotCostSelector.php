<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Models\LotCostVersion;
use Carbon\CarbonImmutable;
use Closure;

final class LotCostSelector
{
    /**
     * Caller owns the report snapshot; this selector performs no authorization or writes.
     *
     * @param  list<string>  $lotIds
     * @return array<string,array{lot_id:string,cost_status:string,cost_version_id:?string,cost_version:?int,unit_cost:?string,recorded_at:?string}>
     */
    public function select(array $lotIds, string $costAsOf, string $connection = 'mysql_report', ?Closure $constrainVersions = null): array
    {
        $result = [];
        foreach (array_values(array_unique($lotIds)) as $id) {
            $result[$id] = ['lot_id' => $id, 'cost_status' => 'PENDING', 'cost_version_id' => null, 'cost_version' => null, 'unit_cost' => null, 'recorded_at' => null];
        }
        $time = CarbonImmutable::parse($costAsOf)->utc()->format('Y-m-d H:i:s.u');
        $query = LotCostVersion::on($connection)->whereIn('lot_id', array_keys($result))->where('recorded_at', '<=', $time);
        if ($constrainVersions !== null) {
            $constrainVersions($query);
        }
        foreach ($query->orderBy('lot_id')->orderByDesc('recorded_at')->orderByDesc('version')->get() as $cost) {
            if ($result[$cost->lot_id]['cost_version_id'] === null) {
                $result[$cost->lot_id] = ['lot_id' => $cost->lot_id, 'cost_status' => 'KNOWN', 'cost_version_id' => $cost->id, 'cost_version' => $cost->version,
                    'unit_cost' => $cost->unit_cost, 'recorded_at' => $cost->recorded_at->utc()->format('Y-m-d\TH:i:s.u\Z')];
            }
        }

        return $result;
    }
}
