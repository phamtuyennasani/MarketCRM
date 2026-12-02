<?php

namespace App\Modules\Inventory\Queries;

use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Resources\OpeningResource;
use App\Support\Http\PageParameters;
use Illuminate\Auth\Access\AuthorizationException;

final class OpeningQuery
{
    public function __construct(private Access $access, private ReadSnapshot $snapshot, private OpeningResource $resource) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listing(User $actor, array $filters, PageParameters $page): array
    {
        $manage = [];
        $stock = [];
        foreach ($this->access->sites($actor, false) as $site) {
            if ($this->access->allows($actor, 'opening-balances.manage', $site->id)) {
                $manage[] = $site->id;
            }
            if ($this->access->allows($actor, 'stock.view', $site->id)) {
                $stock[] = $site->id;
            }
        }
        if (($manage === [] && $stock === []) || (isset($filters['site_id']) && ! in_array($filters['site_id'], [...$manage, ...$stock], true))) {
            throw new AuthorizationException;
        }

        return $this->snapshot->run(function () use ($actor, $filters, $page, $manage, $stock): array {
            $query = OpeningBalance::on('mysql_report')->with('site')->where(function ($query) use ($manage, $stock): void {
                $query->whereIn('site_id', $manage)->orWhere(fn ($query) => $query->whereIn('site_id', $stock)->where('status', 'POSTED'));
            })->when($filters['site_id'] ?? null, fn ($query, $id) => $query->where('site_id', $id))
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status));
            if (($filters['search'] ?? '') !== '') {
                $search = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $filters['search']).'%';
                $query->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '='", [$search]);
            }
            $rows = $query->orderByDesc('opening_at')->orderBy('id')->paginate($page->perPage, ['*'], 'page', $page->page);

            return ['data' => $rows->getCollection()->map(fn ($document) => $this->resource->summary($actor, $document))->all(), 'total' => $rows->total()];
        });
    }

    /** @return list<array<string, mixed>> */
    public function sharedLots(User $actor): array
    {
        $origins = [];
        foreach ($this->access->sites($actor, false) as $site) {
            if ($this->access->allows($actor, 'opening-balances.manage', $site->id) || $this->access->allows($actor, 'stock.view', $site->id)) {
                $origins[] = $site->id;
            }
        }

        return $this->snapshot->run(fn () => array_values(Lot::on('mysql_report')->with('product')->where('origin_type', 'OPENING')
            ->whereHas('openingBalance', fn ($query) => $query->where('status', 'POSTED')->whereIn('site_id', $origins))->orderBy('lot_code')->orderBy('id')->get()
            ->map(fn (Lot $lot) => ['id' => $lot->id, 'lot_code' => $lot->lot_code, 'product' => ['id' => $lot->product_id, 'code' => $lot->product->code, 'name' => $lot->product->name]])->all()));
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $id): array
    {
        return $this->snapshot->run(fn () => $this->resource->make($actor, OpeningBalance::on('mysql_report')->with('site')->findOrFail($id)));
    }
}
