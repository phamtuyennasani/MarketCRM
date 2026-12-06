<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\LotSalePriceSuggestion;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Inventory\Services\CostDueDate;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use stdClass;

/** Unique-lot ST-003 projection; cost is global, suggestions retain their site-specific version. */
final readonly class LotPricingReadModel
{
    public function __construct(private LotPricingAccess $access, private ReadSnapshot $snapshot,
        private LotPricingSourceProof $proof, private DashboardSourceVisibility $visibility, private CostDueDate $due,
        private Clock $clock, private CanonicalPayload $canonical) {}

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters, bool $forExport = false): array
    {
        $sites = $this->access->sites($actor, $filters['site_id']);
        $grants = $this->access->grants($actor, $sites);
        $supplierCoverage = count($grants['suppliers.view']) === count($sites);
        if ($filters['supplier_id'] !== null && ! $supplierCoverage) {
            throw new AuthorizationException('Bạn không có quyền lọc nhà cung cấp trên toàn bộ sạp đã chọn.');
        }
        $capturedAt = $this->clock->now()->format('Y-m-d\TH:i:s.u\Z');
        $result = $this->snapshot->run(function (Connection $db) use ($filters, $sites, $grants, $supplierCoverage, $capturedAt, $forExport): array {
            $query = Lot::on($db->getName())->with(['product', 'supplier'])->where(fn ($q) => $this->related($q, $sites));
            if ($filters['supplier_id'] !== null) {
                $query->where('supplier_id', $filters['supplier_id']);
            }
            $lots = $query->orderBy('cost_due_date')->orderBy('lot_code')->orderBy('id')->limit(20001)->get();
            if ($lots->count() > 20000) {
                throw new DomainError('LOT_PRICING_SCOPE_LIMIT', 'Có quá nhiều lô. Hãy chọn sạp hoặc nhà cung cấp để thu hẹp phạm vi.', 422);
            }
            $siteModels = $db->table('sites')->whereIn('id', $sites)->orderBy('code')->get(['id', 'code', 'name'])->keyBy('id');
            $lotIds = array_values($lots->map(fn (Lot $lot): string => $lot->id)->all());
            $contexts = $this->contexts($db, $lotIds, $sites);
            $siteHistory = $this->siteHistory($db, $lotIds, $sites);
            $costs = LotCostVersion::on($db->getName())->whereIn('id', $lots->pluck('current_cost_version_id')->filter()->all())->get();
            $costMap = $costs->keyBy('id');
            $valuationRequests = $db->table('lot_valuation_requests')->whereIn('cost_version_id', $costs->modelKeys())->get()->keyBy('cost_version_id');
            $latest = $db->table('lot_sale_price_suggestions')->whereIn('lot_id', $lots->modelKeys())->whereIn('site_id', $sites)
                ->select('lot_id', 'site_id')->selectRaw('MAX(version) AS latest_version')->groupBy('lot_id', 'site_id');
            $sales = LotSalePriceSuggestion::on($db->getName())->from('lot_sale_price_suggestions as p')->joinSub($latest, 'latest',
                fn ($join) => $join->on('latest.lot_id', '=', 'p.lot_id')->on('latest.site_id', '=', 'p.site_id')->on('latest.latest_version', '=', 'p.version'))
                ->select('p.*')->orderBy('p.id')->limit(20001)->get();
            if ($sales->count() > 20000) {
                throw new DomainError('LOT_PRICING_SCOPE_LIMIT', 'Có quá nhiều ngữ cảnh giá theo sạp. Hãy chọn một sạp.', 422);
            }
            $sales = $sales->filter(fn (LotSalePriceSuggestion $price): bool => isset($contexts[$price->lot_id][$price->site_id]) && isset($siteHistory[$price->lot_id.'|'.$price->site_id]))->values();
            $saleMap = $sales->keyBy(fn (LotSalePriceSuggestion $price): string => $price->lot_id.'|'.$price->site_id);
            $proof = $this->proof->capture($db, $lots, $costs, $sales, $capturedAt);
            [$rawStats, $stats] = $this->stock($db, $lotIds, $grants['stock.view'], $capturedAt);
            $rows = [];
            $manifest = [];
            $allPricesProven = true;
            $allStockAvailable = count($grants['stock.view']) === count($sites);
            foreach ($lots as $lot) {
                $visible = array_keys($contexts[$lot->id] ?? []);
                sort($visible, SORT_STRING);
                $single = count($visible) === 1 ? $visible[0] : null;
                $requiresSite = count($visible) > 1;
                $cost = $lot->current_cost_version_id === null ? null : $costMap->get($lot->current_cost_version_id);
                $costMissing = $lot->cost_status === 'PENDING' && $lot->current_cost_version_id === null;
                $costProven = $costMissing || ($lot->cost_status === 'KNOWN' && $cost !== null && $cost->lot_id === $lot->id && ($proof['costs'][$cost->id]['valid'] ?? false));
                $saleMissing = false;
                $salesProven = true;
                foreach ($visible as $site) {
                    $price = $saleMap->get($lot->id.'|'.$site);
                    $saleMissing = $saleMissing || $price === null;
                    $salesProven = $salesProven && ($price === null || ($proof['sales'][$price->id]['valid'] ?? false));
                }
                $pricesProven = $costProven && $salesProven;
                $allPricesProven = $allPricesProven && $pricesProven;
                $price = $single === null ? null : $saleMap->get($lot->id.'|'.$single);
                $canReadSale = $single !== null && isset($siteHistory[$lot->id.'|'.$single])
                    && ($price === null || ($proof['sales'][$price->id]['valid'] ?? false));
                $supplierAvailable = array_diff($visible, $grants['suppliers.view']) === [];
                $raw = $rawStats->get($lot->id);
                $stock = $stats->get($lot->id);
                $hasSiteHistory = collect($visible)->every(fn (string $site): bool => isset($siteHistory[$lot->id.'|'.$site]));
                $stockAvailable = $hasSiteHistory && array_diff($visible, $grants['stock.view']) === [] && (int) ($raw->event_count ?? 0) === (int) ($stock->event_count ?? 0);
                $allStockAvailable = $allStockAvailable && $stockAvailable;
                $stockQty = $stockAvailable ? (string) BigDecimal::of($stock->stock_qty ?? '0')->toScale(3) : null;
                $receivedQty = $stockAvailable ? (string) BigDecimal::of($stock->received_qty ?? '0')->toScale(3) : null;
                $overdue = $costMissing && $this->due->isPastDue($lot->cost_due_date?->format('Y-m-d'), $lot->cost_due_timezone);
                $row = ['id' => $lot->id, 'lot_code' => $lot->lot_code, 'version' => $lot->version,
                    'site' => $single === null ? null : (array) $siteModels->get($single),
                    'sites' => array_map(fn (string $id): array => (array) $siteModels->get($id), $visible), 'requires_site' => $requiresSite,
                    'product' => $lot->product->only(['id', 'code', 'name']), 'supplier_available' => $supplierAvailable,
                    'supplier' => $supplierAvailable ? $lot->supplier?->only(['id', 'code', 'name']) : null,
                    'stock_available' => $stockAvailable, 'received_qty' => $receivedQty, 'stock_qty' => $stockQty,
                    'cost_status' => $lot->cost_status, 'cost_available' => $costProven, 'unit_cost' => $costProven ? $cost?->unit_cost : null,
                    'cost_version' => $cost === null || ! $costProven ? null : ['id' => $cost->id, 'version' => $cost->version,
                        'recorded_at' => $cost->recorded_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'source_kind' => $proof['costs'][$cost->id]['source_kind']],
                    'valuation_status' => $cost === null || ! $costProven ? null : $valuationRequests->get($cost->id)?->status,
                    'sale_price' => ['available' => $canReadSale, 'current' => ! $canReadSale || $price === null ? null : [
                        'id' => $price->id, 'suggested_price' => $price->suggested_price, 'version' => $price->version,
                        'effective_at' => $price->effective_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'source_kind' => $proof['sales'][$price->id]['source_kind']]],
                    'missing_cost' => $costMissing, 'missing_sale_price' => $saleMissing,
                    'pricing_pending' => $costMissing || $saleMissing || ! $pricesProven,
                    'prices_proven' => $pricesProven, 'overdue' => $overdue, 'cost_due_date' => $lot->cost_due_date?->format('Y-m-d'),
                    'received_local_date' => $lot->received_local_date?->format('Y-m-d'),
                    'permissions' => ['cost' => $single !== null && $costProven && in_array($single, $grants['costs.manage'], true),
                        'sale' => $canReadSale && (in_array($single, $grants['costs.manage'], true) || in_array($single, $grants['purchase-plans.manage'], true))]];
                $rows[] = $row;
                $manifest[$lot->id] = ['lot' => $lot->getAttributes(), 'cost' => $cost === null ? null : $proof['costs'][$cost->id],
                    'sales' => array_map(fn (string $site): mixed => ($current = $saleMap->get($lot->id.'|'.$site)) === null ? null : $proof['sales'][$current->id], $visible),
                    'stock' => $stock === null ? null : (array) $stock, 'raw_event_count' => (int) ($raw->event_count ?? 0)];
            }
            $filters['include_sold_out'] = $filters['include_sold_out'] || ! $allStockAvailable;
            if (! $filters['include_sold_out']) {
                $rows = array_values(array_filter($rows, fn (array $row): bool => $row['stock_qty'] !== null && BigDecimal::of($row['stock_qty'])->isPositive()));
            }
            $allPricesProven = collect($rows)->every(fn (array $row): bool => $row['prices_proven']);
            $summary = ['available' => $allPricesProven, 'all_count' => $allPricesProven ? count($rows) : null,
                'pending_count' => $allPricesProven ? count(array_filter($rows, fn (array $row): bool => $row['pricing_pending'])) : null,
                'overdue_count' => $allPricesProven ? count(array_filter($rows, fn (array $row): bool => $row['overdue'])) : null,
                'basis' => 'SITE_SUPPLIER_STOCK_FILTERS_WITHOUT_STATUS'];
            if ($filters['status'] === 'PENDING') {
                $rows = array_values(array_filter($rows, fn (array $row): bool => $row['pricing_pending']));
            }
            [$history, $historyFingerprint] = $this->history($db, $lots->keyBy('id'), array_column($rows, 'id'), $sites, $filters['history_page'], $capturedAt);
            $pagination = self::pagination(count($rows), $filters['page']);
            $filters['page'] = $pagination['page'];
            $filters['history_page'] = $history['pagination']['page'];
            $selectedSite = $filters['site_id'] === null ? null : $siteModels->get($filters['site_id']);
            $selectedSupplier = $filters['supplier_id'] === null ? null : $db->table('suppliers')->where('id', $filters['supplier_id'])->first(['id', 'name']);
            $result = ['captured_at' => $capturedAt, 'basis' => 'CURRENT_STATE', 'filters' => $filters,
                'selected_site' => $selectedSite === null ? null : ['id' => $selectedSite->id, 'label' => $selectedSite->name],
                'selected_supplier' => $selectedSupplier === null ? null : ['id' => $selectedSupplier->id, 'label' => $selectedSupplier->name],
                'summary' => $summary, 'rows' => ['data' => array_slice($rows, ($pagination['page'] - 1) * 4, 4), 'pagination' => $pagination],
                'history' => $history, 'scope' => ['site_ids' => $sites, 'costs_available' => true, 'stock_available' => $allStockAvailable,
                    'suppliers_available' => $supplierCoverage, 'can_filter_sold_out' => $allStockAvailable]];
            $fingerprint = $result;
            unset($fingerprint['captured_at']);
            $result['source_fingerprint'] = $this->canonical->hash(['presentation' => $fingerprint, 'all_filtered_rows' => $rows,
                'sources' => array_intersect_key($manifest, array_flip(array_column($rows, 'id'))), 'history' => $historyFingerprint]);
            if ($forExport) {
                $result['_export_rows'] = $rows;
            }

            return $result;
        });
        $this->access->assertCurrent($actor, $sites, $grants);

        return $result;
    }

    /** Correlation works for both the main lot query and the supplier lookup.
     * @param  Builder|EloquentBuilder<Lot>  $query
     * @param  list<string>  $sites
     */
    public function related(Builder|EloquentBuilder $query, array $sites): void
    {
        $query->whereExists(fn (Builder $source) => $source->selectRaw('1')->from('opening_balances')->whereColumn('opening_balances.id', 'lots.opening_balance_id')
            ->where('opening_balances.status', 'POSTED')->whereIn('opening_balances.site_id', $sites))
            ->orWhereExists(fn (Builder $source) => $source->selectRaw('1')->from('goods_receipt_lines as pricing_rl')->join('goods_receipts as pricing_r', 'pricing_r.id', '=', 'pricing_rl.goods_receipt_id')
                ->whereColumn('pricing_rl.id', 'lots.origin_receipt_line_id')->where('pricing_r.status', 'POSTED')->whereIn('pricing_r.site_id', $sites))
            ->orWhereExists(fn (Builder $movement) => $movement->selectRaw('1')->from('stock_movements as pricing_m')->whereColumn('pricing_m.lot_id', 'lots.id')->whereIn('pricing_m.site_id', $sites));
    }

    /** @param list<string> $lots
     * @param  list<string>  $sites
     * @return array<string,array<string,true>>
     */
    private function contexts(Connection $db, array $lots, array $sites): array
    {
        $pairs = $db->table('lots')->join('opening_balances as o', 'o.id', '=', 'lots.opening_balance_id')->where('o.status', 'POSTED')
            ->whereIn('lots.id', $lots)->whereIn('o.site_id', $sites)->get(['lots.id as lot_id', 'o.site_id']);
        $pairs = $pairs->concat($db->table('lots')->join('goods_receipt_lines as l', 'l.id', '=', 'lots.origin_receipt_line_id')
            ->join('goods_receipts as r', 'r.id', '=', 'l.goods_receipt_id')->where('r.status', 'POSTED')->whereIn('lots.id', $lots)->whereIn('r.site_id', $sites)->get(['lots.id as lot_id', 'r.site_id']));
        $pairs = $pairs->concat($db->table('stock_movements')->whereIn('lot_id', $lots)->whereIn('site_id', $sites)->distinct()->get(['lot_id', 'site_id']));
        $result = [];
        foreach ($pairs as $pair) {
            $result[$pair->lot_id][$pair->site_id] = true;
        }

        return $result;
    }

    /** @param list<string> $lots
     * @param  list<string>  $sites
     * @return array<string,true>
     */
    private function siteHistory(Connection $db, array $lots, array $sites): array
    {
        $pairs = $db->table('stock_movements')->where('location_type', 'SITE')->whereIn('lot_id', $lots)->whereIn('site_id', $sites)->distinct()->get(['lot_id', 'site_id']);
        $pairs = $pairs->concat($db->table('stock_balances as b')->join('stock_locations as l', 'l.id', '=', 'b.location_id')->where('l.type', 'SITE')
            ->whereIn('b.lot_id', $lots)->whereIn('l.site_id', $sites)->distinct()->get(['b.lot_id', 'l.site_id']));
        $result = [];
        foreach ($pairs as $pair) {
            $result[$pair->lot_id.'|'.$pair->site_id] = true;
        }

        return $result;
    }

    /** @param list<string> $lots
     * @param  list<string>  $sites
     * @return array{Collection<int|string,stdClass>,Collection<int|string,stdClass>}
     */
    private function stock(Connection $db, array $lots, array $sites, string $capturedAt): array
    {
        $base = $db->table('stock_movements as m')->join('stock_events as e', 'e.id', '=', 'm.event_id')->where('m.location_type', 'SITE')
            ->whereIn('m.lot_id', $lots)->whereIn('m.site_id', $sites);
        $aggregate = static fn (Builder $query) => $query->groupBy('m.lot_id')->select('m.lot_id')->selectRaw("COUNT(DISTINCT e.id) AS event_count, SUM(m.qty_delta) AS stock_qty, SUM(CASE WHEN m.event_type IN ('OPENING','SUPPLIER_RECEIPT') THEN m.qty_delta ELSE 0 END) AS received_qty")->get()->keyBy('lot_id');
        $raw = $aggregate(clone $base);
        $this->visibility->stockAt($base, $capturedAt);

        return [$raw, $aggregate($base)];
    }

    /** @return array{page:int,last_page:int,total:int,per_page:int} */
    private static function pagination(int $total, int $requested): array
    {
        $last = max(1, (int) ceil($total / 4));

        return ['page' => min($requested, $last), 'last_page' => $last, 'total' => $total, 'per_page' => 4];
    }

    /** @param Collection<string,Lot> $lotMap
     * @param  list<string>  $lotIds
     * @param  list<string>  $sites
     * @return array{array<string,mixed>,array<string,mixed>}
     */
    private function history(Connection $db, Collection $lotMap, array $lotIds, array $sites, int $page, string $capturedAt): array
    {
        $costQuery = $db->table('lot_cost_versions')->whereIn('lot_id', $lotIds)
            ->selectRaw("id, 'COST' AS kind, lot_id, NULL AS site_id, version, unit_cost AS after_price, recorded_by AS actor_id, recorded_at AS occurred_at, reason");
        $saleQuery = $db->table('lot_sale_price_suggestions as p')->whereIn('p.lot_id', $lotIds)->whereIn('p.site_id', $sites)
            ->where(fn (Builder $q) => $q->whereExists(fn (Builder $m) => $m->selectRaw('1')->from('stock_movements as sm')->where('sm.location_type', 'SITE')->whereColumn('sm.site_id', 'p.site_id')->whereColumn('sm.lot_id', 'p.lot_id'))
                ->orWhereExists(fn (Builder $b) => $b->selectRaw('1')->from('stock_balances as sb')->join('stock_locations as sl', 'sl.id', '=', 'sb.location_id')->where('sl.type', 'SITE')->whereColumn('sl.site_id', 'p.site_id')->whereColumn('sb.lot_id', 'p.lot_id')))
            ->selectRaw("p.id, 'SALE' AS kind, p.lot_id, p.site_id, p.version, p.suggested_price AS after_price, p.changed_by AS actor_id, p.effective_at AS occurred_at, p.reason");
        $query = $db->query()->fromSub($costQuery->unionAll($saleQuery), 'pricing_history')
            ->where('occurred_at', '<=', CarbonImmutable::parse($capturedAt)->format('Y-m-d H:i:s.u'));
        $pagination = self::pagination($query->count(), $page);
        $headers = $query->orderByDesc('occurred_at')->orderBy('kind')->orderByDesc('id')->offset(($pagination['page'] - 1) * 4)->limit(4)->get();
        $costs = LotCostVersion::on($db->getName())->whereIn('id', $headers->where('kind', 'COST')->pluck('id')->all())->get();
        $sales = LotSalePriceSuggestion::on($db->getName())->whereIn('id', $headers->where('kind', 'SALE')->pluck('id')->all())->get();
        $previous = [];
        foreach ($headers as $header) {
            if ($header->kind === 'COST') {
                $before = LotCostVersion::on($db->getName())->where('lot_id', $header->lot_id)->where('version', '<', $header->version)->orderByDesc('version')->first();
                if ($before !== null) {
                    $costs->push($before);
                }
            } else {
                $before = LotSalePriceSuggestion::on($db->getName())->where('lot_id', $header->lot_id)->where('site_id', $header->site_id)->where('version', '<', $header->version)->orderByDesc('version')->first();
                if ($before !== null) {
                    $sales->push($before);
                }
            }
            $previous[$header->kind.'|'.$header->id] = $before;
        }
        $proof = $this->proof->capture($db, $lotMap->only($headers->pluck('lot_id')->unique()->all())->values(), $costs->unique('id')->values(), $sales->unique('id')->values(), $capturedAt);
        $actors = $db->table('users')->whereIn('id', $headers->pluck('actor_id')->unique()->all())->get(['id', 'name', 'username'])->keyBy('id');
        $siteNames = $db->table('sites')->whereIn('id', $headers->pluck('site_id')->filter()->unique()->all())->get(['id', 'code', 'name'])->keyBy('id');
        $data = [];
        $allAvailable = true;
        foreach ($headers as $header) {
            $key = $header->kind === 'COST' ? 'costs' : 'sales';
            $valid = $proof[$key][$header->id]['valid'];
            $before = $previous[$header->kind.'|'.$header->id];
            $beforeValid = $before === null || $proof[$key][$before->id]['valid'];
            $allAvailable = $allAvailable && $valid && $beforeValid;
            $lot = $lotMap->get($header->lot_id);
            $actor = $actors->get($header->actor_id);
            $data[] = ['id' => $header->id, 'kind' => $header->kind, 'lot_id' => $header->lot_id, 'lot_code' => $lot?->lot_code,
                'site' => $header->site_id === null ? null : (array) $siteNames->get($header->site_id), 'version' => (int) $header->version,
                'actor' => $actor === null ? null : ['name' => $actor->name, ...($header->kind === 'SALE' ? ['username' => $actor->username] : [])],
                'occurred_at' => CarbonImmutable::parse($header->occurred_at, 'UTC')->format('Y-m-d\TH:i:s.u\Z'),
                'before_price' => ! $beforeValid || $before === null ? null : ($before instanceof LotCostVersion ? $before->unit_cost : $before->suggested_price),
                'before_available' => $beforeValid, 'after_price' => $valid ? $header->after_price : null,
                'reason' => $header->reason, 'available' => $valid, 'source_kind' => $proof[$key][$header->id]['source_kind']];
        }

        return [['available' => $allAvailable, 'data' => $data, 'pagination' => $pagination], ['headers' => $headers->map(fn ($row) => (array) $row)->all(), 'proof' => $proof]];
    }
}
