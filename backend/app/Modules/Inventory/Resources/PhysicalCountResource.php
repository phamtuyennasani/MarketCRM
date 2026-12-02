<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Resources;

use App\Models\User;
use App\Modules\Identity\Access;

final class PhysicalCountResource
{
    public function __construct(private Access $access) {}

    /** Never expose the internal source manifest wholesale.
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $bookRows
     * @return list<array<string, mixed>>
     */
    public function make(User $actor, string $siteId, array $rows, array $bookRows): array
    {
        $labels = array_column($bookRows, null, 'lot_id');
        $sources = $this->access->allows($actor, 'transfers.view', $siteId);
        $result = [];
        foreach ($rows as $row) {
            $label = $labels[$row['lot_id']] ?? null;
            $observations = [];
            foreach ($row['observation_manifest'] as $observation) {
                $item = ['observed_location' => $observation['observed_location'], 'unresolved_qty' => $observation['unresolved_qty']];
                if ($sources) {
                    $item['transfer_id'] = $observation['transfer_id'];
                    $item['discrepancy_id'] = $observation['id'];
                }
                $observations[] = $item;
            }
            $result[] = ['lot_id' => $row['lot_id'], 'lot_code' => $label['lot_code'] ?? null,
                'excluded_qty' => $row['excluded_qty'], 'physical_qty' => $row['physical_qty'],
                'separation_confirmed' => $row['separation_confirmed'], 'observations' => $observations];
        }

        return $result;
    }
}
