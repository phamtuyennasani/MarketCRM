<?php

namespace App\Modules\Inventory\Queries;

use App\Models\Lot;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Resources\LotResource;
use App\Support\Http\PageParameters;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use stdClass;

final class InventoryQuery
{
    public function __construct(private ReadSnapshot $snapshot, private Access $access, private LotResource $lots) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function balances(User $actor, array $filters, PageParameters $page): array
    {
        return $this->balancesForSites($actor, [$filters['site_id']], $filters, $page);
    }

    /**
     * @param  list<string>  $siteIds
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function balancesForSites(User $actor, array $siteIds, array $filters, PageParameters $page): array
    {
        $this->authorizeSites($actor, $siteIds);

        return $this->snapshot->run(function (Connection $db) use ($actor, $siteIds, $filters, $page): array {
            $rows = $this->balanceBuilder($db, $filters, $siteIds)->orderBy('lot_id')->orderBy('condition')->orderBy('site_id')->paginate($page->perPage, ['*'], 'page', $page->page);
            $data = [];
            foreach ($rows as $row) {
                $lot = Lot::on('mysql_report')->with('product')->whereKey($row->lot_id)->firstOrFail();
                $data[] = ['site_id' => $row->site_id, 'location_id' => $row->location_id, 'lot' => $this->lots->make($actor, $lot, $row->site_id, $filters['cost_as_of'] ?? null), 'condition' => $row->condition, 'qty' => self::quantity($row->qty), 'balance_version' => isset($row->balance_version) ? (int) $row->balance_version : null, 'updated_at' => self::timestamp($row->updated_at)];
            }

            return ['data' => $data, 'total' => $rows->total()];
        });
    }

    /**
     * Office projection: one row per product at a site, independent of lot count.
     *
     * The grouping happens inside SQL before pagination. The unpaginated summary,
     * group count and displayed rows are read in the same report snapshot. Keep
     * balancesForSites() as the lot-level API/detail projection.
     *
     * @param  list<string>  $siteIds
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function productBalancesForSites(User $actor, array $siteIds, array $filters, PageParameters $page): array
    {
        $this->authorizeSites($actor, $siteIds);

        return $this->snapshot->run(function (Connection $db) use ($siteIds, $filters, $page): array {
            $grouped = $this->productBalanceBuilder($db, $filters, $siteIds);
            $summary = $db->query()->fromSub(clone $grouped, 'products_at_sites')
                ->selectRaw('COALESCE(SUM(qty), 0) AS qty, COALESCE(SUM(sellable_qty), 0) AS sellable_qty, COALESCE(SUM(hold_qty), 0) AS hold_qty')->first();
            $rows = $grouped->orderBy('products.code')->orderBy('products.id')->orderBy('balances.site_id')
                ->paginate($page->perPage, ['*'], 'page', $page->page);

            return [
                'data' => $rows->getCollection()->map(fn (stdClass $row): array => [
                    'site_id' => $row->site_id,
                    'product' => ['id' => $row->id, 'code' => $row->code, 'name' => $row->name],
                    'qty' => self::quantity($row->qty),
                    'sellable_qty' => self::quantity($row->sellable_qty),
                    'hold_qty' => self::quantity($row->hold_qty),
                    'updated_at' => self::timestamp($row->updated_at),
                ])->all(),
                'total' => $rows->total(),
                'summary' => [
                    'qty' => self::quantity($summary->qty ?? '0'),
                    'sellable_qty' => self::quantity($summary->sellable_qty ?? '0'),
                    'hold_qty' => self::quantity($summary->hold_qty ?? '0'),
                ],
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function availability(User $actor, array $filters, PageParameters $page): array
    {
        $this->access->authorize($actor, 'stock.view', $filters['site_id']);

        return $this->snapshot->run(function (Connection $db) use ($filters, $page): array {
            $base = $this->balanceBuilder($db, $filters);
            $rows = $db->query()->fromSub($base, 'balances')->join('lots', 'lots.id', '=', 'balances.lot_id')->join('products', 'products.id', '=', 'lots.product_id')
                ->select(['products.id', 'products.code', 'products.name'])->selectRaw("SUM(CASE WHEN balances.`condition` = 'SELLABLE' THEN balances.qty ELSE 0 END) AS sellable_qty, SUM(CASE WHEN balances.`condition` = 'HOLD' THEN balances.qty ELSE 0 END) AS hold_qty, MAX(balances.updated_at) AS updated_at")
                ->groupBy('products.id', 'products.code', 'products.name')->orderBy('products.code')->orderBy('products.id')->paginate($page->perPage, ['*'], 'page', $page->page);

            return ['data' => $rows->getCollection()->map(fn (stdClass $row) => ['product' => ['id' => $row->id, 'code' => $row->code, 'name' => $row->name], 'site_id' => $filters['site_id'], 'sellable_qty' => self::quantity($row->sellable_qty), 'hold_qty' => self::quantity($row->hold_qty), 'updated_at' => self::timestamp($row->updated_at)])->all(), 'total' => $rows->total()];
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function movements(User $actor, array $filters, PageParameters $page): array
    {
        return $this->movementsForSites($actor, [$filters['site_id']], $filters, $page);
    }

    /**
     * @param  list<string>  $siteIds
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function movementsForSites(User $actor, array $siteIds, array $filters, PageParameters $page): array
    {
        $this->authorizeSites($actor, $siteIds);

        return $this->snapshot->run(function (Connection $db) use ($actor, $siteIds, $filters, $page): array {
            $query = $this->ledgerBuilder($db, $filters, $siteIds)->select(['movements.id', 'movements.site_id', 'movements.event_id', 'movements.lot_id', 'movements.condition', 'movements.qty_delta', 'movements.shift_id', 'movements.business_period_id', 'events.type', 'events.source_document_type', 'events.source_document_id', 'events.posted_at']);
            if (isset($filters['from_at'])) {
                $query->where('events.posted_at', '>=', self::sqlTime($filters['from_at']));
            }
            if (isset($filters['to_at'])) {
                $query->where('events.posted_at', '<=', self::sqlTime($filters['to_at']));
            }
            $rows = $query->orderByDesc('events.posted_at')->orderBy('movements.id')->paginate($page->perPage, ['*'], 'page', $page->page);
            $data = [];
            foreach ($rows as $row) {
                $lot = Lot::on('mysql_report')->with('product')->whereKey($row->lot_id)->firstOrFail();
                $data[] = ['id' => $row->id, 'event_id' => $row->event_id, 'event_type' => $row->type, 'posted_at' => self::timestamp($row->posted_at), 'site_id' => $row->site_id, 'lot' => $this->lots->make($actor, $lot, $row->site_id, $filters['cost_as_of'] ?? null), 'condition' => $row->condition, 'qty_delta' => self::quantity($row->qty_delta), 'shift_id' => $row->shift_id, 'business_period_id' => $row->business_period_id, 'source' => ['type' => $row->source_document_type, 'id' => $row->source_document_id]];
            }

            return ['data' => $data, 'total' => $rows->total()];
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function market(User $actor, array $filters, PageParameters $page): array
    {
        $this->access->authorize($actor, 'stock.market.view');

        return $this->snapshot->run(function (Connection $db) use ($filters, $page): array {
            $products = $db->table('products')->select(['id', 'code', 'name'])->when($filters['product_id'] ?? null, fn ($query, $id) => $query->where('id', $id))->orderBy('code')->orderBy('id')->paginate($page->perPage, ['*'], 'page', $page->page);
            $historical = isset($filters['as_of']);
            $totalsQuery = $db->table($historical ? 'stock_movements as balances' : 'stock_balances as balances');
            if ($historical) {
                $totalsQuery->join('stock_events as events', 'events.id', '=', 'balances.event_id')->where('events.posted_at', '<=', self::sqlTime($filters['as_of']));
            }
            $quantity = $historical ? 'balances.qty_delta' : 'balances.qty';
            $updated = $historical ? 'events.posted_at' : 'balances.updated_at';
            $totals = $totalsQuery->join('stock_locations as locations', 'locations.id', '=', 'balances.location_id')->join('lots', 'lots.id', '=', 'balances.lot_id')->whereIn('lots.product_id', $products->getCollection()->pluck('id'))
                ->select(['lots.product_id', 'locations.site_id', 'locations.type as location_type'])->selectRaw("SUM(CASE WHEN balances.`condition` = 'SELLABLE' THEN {$quantity} ELSE 0 END) AS sellable_qty, SUM(CASE WHEN balances.`condition` = 'HOLD' THEN {$quantity} ELSE 0 END) AS hold_qty, MAX({$updated}) AS updated_at")
                ->when($filters['condition'] ?? null, fn ($query, $condition) => $query->where('balances.condition', $condition))->groupBy('lots.product_id', 'locations.type', 'locations.site_id')->get()->groupBy('product_id');
            // This projection deliberately never selects lots.id, suppliers, sources or costs.
            $data = $products->getCollection()->map(function (stdClass $product) use ($totals): array {
                $rows = $totals->get($product->id) ?? collect();
                $transit = $rows->firstWhere('location_type', 'TRANSIT');
                $system = BigDecimal::of('0');
                foreach ($rows as $row) {
                    $system = $system->plus($row->sellable_qty)->plus($row->hold_qty);
                }

                return ['product' => ['id' => $product->id, 'code' => $product->code, 'name' => $product->name],
                    'sites' => $rows->where('location_type', 'SITE')->map(fn (stdClass $row): array => [
                        'site_id' => $row->site_id, 'sellable_qty' => self::quantity($row->sellable_qty), 'hold_qty' => self::quantity($row->hold_qty), 'updated_at' => self::timestamp($row->updated_at),
                    ])->values()->all(),
                    'transit' => ['sellable_qty' => self::quantity($transit->sellable_qty ?? '0'), 'hold_qty' => self::quantity($transit->hold_qty ?? '0'), 'updated_at' => self::timestamp($transit?->updated_at)],
                    'system_stock_qty' => (string) $system->toScale(3)];
            })->all();

            return ['data' => $data, 'total' => $products->total()];
        });
    }

    /** @return Collection<int, Site> */
    public function relatedSites(User $actor, string $lotId): Collection
    {
        $sites = $this->access->siteAccess($actor, false)->sitesWith(['stock.view']);
        if ($sites->isEmpty()) {
            throw new AuthorizationException;
        }

        return $this->snapshot->run(function (Connection $db) use ($sites, $lotId): Collection {
            $history = $db->table('stock_movements')->where('location_type', 'SITE')->where('lot_id', $lotId)->whereIn('site_id', $sites->modelKeys())->distinct()->pluck('site_id');
            $balances = $db->table('stock_balances as b')->join('stock_locations as l', 'l.id', '=', 'b.location_id')
                ->where('l.type', 'SITE')->where('b.lot_id', $lotId)->whereIn('l.site_id', $sites->modelKeys())->distinct()->pluck('l.site_id');
            $related = $sites->whereIn('id', $history->merge($balances));
            if ($related->isEmpty()) {
                throw new AuthorizationException('Lô không có lịch sử tại điểm trong quyền xem.');
            }

            return $related;
        });
    }

    /** @return array<string, mixed> */
    public function lot(User $actor, string $id, string $siteId): array
    {
        $this->access->authorize($actor, 'stock.view', $siteId);

        return $this->snapshot->run(function (Connection $db) use ($actor, $id, $siteId): array {
            if (! $db->table('stock_movements')->where('location_type', 'SITE')->where('site_id', $siteId)->where('lot_id', $id)->exists()
                && ! $db->table('stock_balances')->join('stock_locations', 'stock_locations.id', '=', 'stock_balances.location_id')->where('stock_locations.type', 'SITE')->where('stock_locations.site_id', $siteId)->where('lot_id', $id)->exists()) {
                throw new AuthorizationException('Lô không có lịch sử tại điểm trong quyền xem.');
            }
            $lot = Lot::on('mysql_report')->with('product')->findOrFail($id);

            return ['lot' => $this->lots->make($actor, $lot, $siteId), 'site_id' => $siteId, 'balances' => $db->table('stock_balances')->join('stock_locations', 'stock_locations.id', '=', 'stock_balances.location_id')->where('stock_locations.type', 'SITE')->where('stock_locations.site_id', $siteId)->where('lot_id', $id)->select(['condition', 'qty', 'stock_balances.version as balance_version', 'stock_balances.updated_at'])->orderBy('condition')->get()->map(fn (stdClass $row) => ['condition' => $row->condition, 'qty' => self::quantity($row->qty), 'balance_version' => (int) $row->balance_version, 'updated_at' => self::timestamp($row->updated_at)])->all()];
        });
    }

    /** @param array<string, mixed> $filters
     * @param  list<string>|null  $siteIds
     */
    private function balanceBuilder(Connection $db, array $filters, ?array $siteIds = null): Builder
    {
        $siteIds ??= [$filters['site_id']];
        if (isset($filters['as_of'])) {
            return $this->ledgerBuilder($db, $filters, $siteIds)->select(['movements.site_id', 'movements.location_id', 'movements.lot_id', 'movements.condition'])->selectRaw('SUM(movements.qty_delta) AS qty, MAX(events.posted_at) AS updated_at')
                ->groupBy('movements.site_id', 'movements.location_id', 'movements.lot_id', 'movements.condition')->havingRaw('SUM(movements.qty_delta) <> 0');
        }

        return $db->table('stock_balances as balances')->join('stock_locations as locations', 'locations.id', '=', 'balances.location_id')->join('lots', 'lots.id', '=', 'balances.lot_id')->where('locations.type', 'SITE')->whereIn('locations.site_id', $siteIds)
            ->when($filters['product_id'] ?? null, fn ($query, $id) => $query->where('lots.product_id', $id))->when($filters['lot_id'] ?? null, fn ($query, $id) => $query->where('balances.lot_id', $id))->when($filters['condition'] ?? null, fn ($query, $condition) => $query->where('balances.condition', $condition))
            ->select(['locations.site_id', 'balances.location_id', 'balances.lot_id', 'balances.condition', 'balances.qty', 'balances.version as balance_version', 'balances.updated_at']);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $siteIds
     */
    private function productBalanceBuilder(Connection $db, array $filters, array $siteIds): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return $db->query()->fromSub($this->balanceBuilder($db, $filters, $siteIds), 'balances')
            ->join('lots', 'lots.id', '=', 'balances.lot_id')->join('products', 'products.id', '=', 'lots.product_id')
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query
                ->whereRaw('CONVERT(products.code USING utf8mb4) LIKE ?', ['%'.$search.'%'])->orWhere('products.name', 'like', '%'.$search.'%')))
            ->select(['balances.site_id', 'products.id', 'products.code', 'products.name'])
            ->selectRaw("SUM(balances.qty) AS qty, SUM(CASE WHEN balances.`condition` = 'SELLABLE' THEN balances.qty ELSE 0 END) AS sellable_qty, SUM(CASE WHEN balances.`condition` = 'HOLD' THEN balances.qty ELSE 0 END) AS hold_qty, MAX(balances.updated_at) AS updated_at")
            ->groupBy('balances.site_id', 'products.id', 'products.code', 'products.name');
    }

    /** @param array<string, mixed> $filters
     * @param  list<string>|null  $siteIds
     */
    private function ledgerBuilder(Connection $db, array $filters, ?array $siteIds = null): Builder
    {
        $siteIds ??= [$filters['site_id']];

        return $db->table('stock_movements as movements')->join('stock_events as events', 'events.id', '=', 'movements.event_id')->join('lots', 'lots.id', '=', 'movements.lot_id')->where('movements.location_type', 'SITE')->whereIn('movements.site_id', $siteIds)
            ->when($filters['product_id'] ?? null, fn ($query, $id) => $query->where('lots.product_id', $id))->when($filters['lot_id'] ?? null, fn ($query, $id) => $query->where('movements.lot_id', $id))->when($filters['condition'] ?? null, fn ($query, $condition) => $query->where('movements.condition', $condition))
            ->when($filters['as_of'] ?? null, fn ($query, $time) => $query->where('events.posted_at', '<=', self::sqlTime($time)));
    }

    /** @param list<string> $siteIds */
    private function authorizeSites(User $actor, array $siteIds): void
    {
        if ($siteIds === []) {
            throw new AuthorizationException;
        }
        foreach ($siteIds as $siteId) {
            $this->access->authorize($actor, 'stock.view', $siteId);
        }
    }

    private static function quantity(string $value): string
    {
        return (string) BigDecimal::of($value)->toScale(3);
    }

    private static function timestamp(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->format('Y-m-d\TH:i:s.u\Z');
    }

    private static function sqlTime(string $time): string
    {
        return str_replace(['T', 'Z'], [' ', ''], $time);
    }
}
