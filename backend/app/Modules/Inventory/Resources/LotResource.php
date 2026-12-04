<?php

namespace App\Modules\Inventory\Resources;

use App\Models\Lot;
use App\Models\User;
use App\Modules\Identity\Access;

final class LotResource
{
    public function __construct(private Access $access) {}

    /** @return array<string, mixed> */
    public function make(User $actor, Lot $lot, string $siteId, ?string $costAsOf = null): array
    {
        $result = ['id' => $lot->id, 'lot_code' => $lot->lot_code,
            'product' => ['id' => $lot->product_id, 'code' => $lot->product->code, 'name' => $lot->product->name],
            'origin_type' => $lot->origin_type, 'origin_received_at' => $lot->origin_received_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'fifo_at' => $lot->fifo_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'fifo_date_estimated' => $lot->fifo_date_estimated, 'fifo_estimation_reason' => $lot->fifo_estimation_reason];
        if ($this->access->allows($actor, 'suppliers.view', $siteId)) {
            $result['supplier'] = $lot->supplier ? ['id' => $lot->supplier->id, 'code' => $lot->supplier->code, 'name' => $lot->supplier->name] : null;
        }
        if ($this->access->allows($actor, 'costs.view', $siteId)) {
            $cost = $costAsOf === null ? $lot->currentCostVersion : $lot->costVersions()->where('recorded_at', '<=', str_replace(['T', 'Z'], [' ', ''], $costAsOf))->orderByDesc('recorded_at')->orderByDesc('version')->first();
            $result += ['unit_cost' => $cost?->unit_cost, 'cost_status' => $cost ? 'KNOWN' : 'PENDING', 'cost_due_date' => $lot->cost_due_date?->format('Y-m-d')];
        }
        $suggestion = $lot->salePriceSuggestions()->where('site_id', $siteId)->orderByDesc('version')->first();
        if ($suggestion !== null) {
            $result['suggested_sale_price'] = $suggestion->suggested_price;
            $result['suggested_sale_price_version'] = $suggestion->version;
        }

        return $result;
    }
}
