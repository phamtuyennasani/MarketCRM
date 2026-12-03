<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\Shift;
use App\Support\Decimal\Quantity;

final class TransferLedger
{
    /** @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    public function dispatch(Shift $shift, string $sourceLocationId, string $transitLocationId, array $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            $lines[] = $this->line($shift, $sourceLocationId, $item['lot_id'], 'SELLABLE', Quantity::of($item['qty'])->negated()->toString());
            $lines[] = $this->line($shift, $transitLocationId, $item['lot_id'], 'SELLABLE', $item['qty']);
        }

        return $lines;
    }

    /** @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    public function receipt(Shift $shift, string $destinationLocationId, string $transitLocationId, array $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            if ($item['accepted_qty'] !== '0.000') {
                $lines[] = $this->line($shift, $transitLocationId, $item['lot_id'], 'SELLABLE', Quantity::of($item['accepted_qty'])->negated()->toString());
            }
            foreach ($item['allocations'] as $allocation) {
                $lines[] = $this->line($shift, $destinationLocationId, $item['lot_id'], $allocation['condition'], $allocation['qty']);
            }
        }

        return $lines;
    }

    /** @return list<array<string, mixed>> */
    public function waste(Shift $shift, string $transitLocationId, string $lotId, string $qty): array
    {
        return [$this->line($shift, $transitLocationId, $lotId, 'SELLABLE', Quantity::of($qty)->negated()->toString())];
    }

    /** @return list<array<string, mixed>> */
    public function returnReceipt(Shift $shift, string $sourceLocationId, string $transitLocationId, string $lotId, string $qty, string $condition): array
    {
        return [$this->line($shift, $transitLocationId, $lotId, 'SELLABLE', Quantity::of($qty)->negated()->toString()),
            $this->line($shift, $sourceLocationId, $lotId, $condition, $qty)];
    }

    /** @return array<string, mixed> */
    private function line(Shift $shift, string $locationId, string $lotId, string $condition, string $delta): array
    {
        return ['site_id' => $shift->site_id, 'location_id' => $locationId, 'lot_id' => $lotId, 'condition' => $condition,
            'qty_delta' => $delta, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id];
    }
}
