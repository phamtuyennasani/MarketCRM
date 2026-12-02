<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Queries;

use App\Models\Reason;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\Transfer;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Transfers\TransfersAccess;

final class TransferOperationCatalog
{
    public function __construct(private Access $access, private TransfersAccess $reads, private ReadSnapshot $snapshot) {}

    /** @return array<string, mixed> */
    public function source(User $actor, string $siteId): array
    {
        $this->reads->viewSite($actor, $siteId);
        $this->access->authorize($actor, 'transfers.create', $siteId);
        $this->access->authorize($actor, 'stock.view', $siteId);

        return $this->snapshot->run(function () use ($siteId): array {
            $site = Site::on('mysql_report')->findOrFail($siteId);
            $lots = StockBalance::on('mysql_report')->with(['lot.product'])
                ->whereHas('location', fn ($location) => $location->where('type', 'SITE')->where('site_id', $siteId))
                ->where('condition', 'SELLABLE')->where('qty', '>', '0')->get()
                ->sortBy(fn (StockBalance $balance): string => $balance->lot->fifo_at->format('Y-m-d H:i:s.u').'|'.$balance->lot_id)->values()
                ->map(fn (StockBalance $balance): array => ['lot_id' => $balance->lot_id, 'lot_code' => $balance->lot->lot_code,
                    'product' => $balance->lot->product->only(['id', 'code', 'name']), 'available_qty' => $balance->qty,
                    'fifo_at' => $balance->lot->fifo_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'fifo_date_estimated' => $balance->lot->fifo_date_estimated])->all();

            return ['source_site' => $site->only(['id', 'code', 'name']),
                'destinations' => Site::on('mysql_report')->where('is_active', true)->whereKeyNot($siteId)->orderBy('code')->get(['id', 'code', 'name'])
                    ->map(fn (Site $destination): array => $destination->only(['id', 'code', 'name']))->all(),
                'lots' => $lots];
        });
    }

    /** @return list<array<string,mixed>> */
    public function wasteReasons(User $actor, Transfer $transfer, string $siteId): array
    {
        abort_unless($this->reads->allowsAt($actor, $transfer, 'transfers.reconcile', $siteId), 403);
        $this->access->authorize($actor, 'wastage.create', $siteId);

        return array_values(Reason::query()->where('type', 'WASTE')->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])
            ->map(fn (Reason $reason): array => $reason->only(['id', 'code', 'name']))->all());
    }
}
