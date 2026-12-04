<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Queries;

use App\Models\Lot;
use App\Models\LotSalePriceSuggestion;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

final class LotSalePriceQuery
{
    public function __construct(private Access $access, private ReadSnapshot $snapshots) {}

    /** @return array<string, mixed> */
    public function history(User $actor, string $lotId, string $siteId): array
    {
        $allowed = false;
        foreach (['stock.view', 'costs.view', 'purchase-plans.view', 'sales.view'] as $perm) {
            if ($this->access->allows($actor, $perm, $siteId)) {
                $allowed = true;
                break;
            }
        }
        if (! $allowed) {
            throw new AuthorizationException('Bạn không có quyền xem giá bán dự kiến tại sạp này.');
        }

        return $this->snapshots->run(function () use ($lotId, $siteId): array {
            $lot = Lot::on('mysql_report')->with('product')->findOrFail($lotId);
            $rows = LotSalePriceSuggestion::on('mysql_report')
                ->with('actor')
                ->where('lot_id', $lot->id)
                ->where('site_id', $siteId)
                ->orderByDesc('version')
                ->get();

            return [
                'lot_id' => $lot->id,
                'lot_code' => $lot->lot_code,
                'site_id' => $siteId,
                'product' => $lot->product->only(['id', 'code', 'name']),
                'current' => $rows->first() ? $this->row($rows->first()) : null,
                'history' => $rows->map(fn (LotSalePriceSuggestion $row): array => $this->row($row))->values()->all(),
            ];
        });
    }

    /** @return array<string, mixed> */
    private function row(LotSalePriceSuggestion $row): array
    {
        return [
            'id' => $row->id,
            'version' => $row->version,
            'suggested_price' => $row->suggested_price,
            'reason' => $row->reason,
            'changed_by' => $row->actor->only(['id', 'name', 'username']),
            'effective_at' => $row->effective_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
        ];
    }
}
