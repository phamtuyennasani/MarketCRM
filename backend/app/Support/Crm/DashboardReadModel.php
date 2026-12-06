<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Reporting\Services\ReportMath;
use App\Modules\Reporting\Services\SalesReportData;
use App\Modules\Reporting\Services\StockReportData;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/** One read-only snapshot for ST-001; only presentation-ready, authorized facts leave this class. */
final readonly class DashboardReadModel
{
    public function __construct(private DashboardAccess $access, private ReadSnapshot $snapshot, private SalesReportData $sales,
        private StockReportData $stock, private DashboardFinancialFacts $financial, private DashboardOperationalFacts $operational,
        private Clock $clock, private CanonicalPayload $canonical, private DashboardSourceVisibility $visibility) {}

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function initial(User $actor, array $filters): array
    {
        $sites = $this->access->sites($actor, $filters['site_id']);
        $data = $this->snapshot->run(fn (Connection $db): array => $this->selection($db, $sites, $filters));
        $this->access->assertCurrent($actor, $sites, []);

        return ['initialFilters' => $data['filters'], 'initialSite' => $data['selected_site'], 'initialPeriod' => $data['selected_period']];
    }

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        $sites = $this->access->sites($actor, $filters['site_id']);
        $sections = $this->access->sections($actor, $sites);
        $capturedAt = $this->clock->now()->format('Y-m-d\TH:i:s.u\Z');
        $result = $this->snapshot->run(function (Connection $db) use ($actor, $filters, $sites, $sections, $capturedAt): array {
            $selection = $this->selection($db, $sites, $filters);
            $filters = $selection['filters'];
            $periods = $filters['business_period_id'] === null ? [] : [$filters['business_period_id']];
            $sourceFilters = [...$filters, 'site_ids' => $sites];
            $stockCoverage = (! $sections['stock'] && ! $sections['costs']) || $this->visibility->stockCoverage($db, $sites, $filters['as_of']);
            if (! $stockCoverage) {
                $sections['stock'] = $sections['costs'] = false;
            }
            // Existing report grains and integer/decimal math are preserved; no client-side financial derivation.
            $sales = $this->sales->capture($actor, $db, $sourceFilters, $periods, committedAsOf: $filters['as_of'], includeSourceRefs: false);
            $stock = $sections['stock'] ? $this->stock->capture($db, $sourceFilters,
                fn (Builder $query) => $this->visibility->stockAt($query, $filters['as_of'])) : ['rows' => []];
            $operations = $this->operational->capture($db, $sourceFilters, $sections, $stock['rows']);
            $finance = $sections['payments'] ? $this->financial->capture($db, $sourceFilters, $periods, includeCustomerNames: $sections['customers']) : null;
            $salesBySite = [];
            foreach ($sales['rows'] as $row) {
                $salesBySite[$row['site_id']] = ReportMath::add($salesBySite[$row['site_id']] ?? '0', $row['net_sales_amount'], 0);
            }
            $allSites = $db->table('sites')->whereIn('id', $sites)->orderBy('code')->orderBy('id')->get(['id', 'code', 'name']);
            $total = $allSites->count();
            $lastPage = max(1, (int) ceil($total / 4));
            $page = min($filters['page'], $lastPage);
            $filters['page'] = $page;
            $table = [];
            foreach ($allSites->slice(($page - 1) * 4, 4) as $site) {
                $table[] = ['id' => $site->id, 'code' => $site->code, 'name' => $site->name,
                    'shift_available' => $sections['shifts'], 'shift' => $operations['shifts_by_site'][$site->id] ?? null,
                    'net_sales_amount' => $periods === [] ? null : ($salesBySite[$site->id] ?? '0'),
                    'checkout_collected_amount' => $finance !== null && $periods !== [] && ($finance['checkout_coverage_by_site'][$site->id] ?? false)
                        ? ($finance['checkout_by_site'][$site->id] ?? '0') : null,
                    'sellable_qty' => $sections['stock'] ? ($operations['sellable_by_site'][$site->id] ?? '0.000') : null];
            }
            $pendingCosts = $operations['pending_costs'];
            unset($pendingCosts['manifest']);
            $result = [...$selection, 'as_of' => $filters['as_of'], 'filters' => $filters,
                'operational_basis' => 'CURRENT_STATE', 'operational_as_of' => $capturedAt,
                'kpis' => [
                    'net_sales' => ['available' => $periods !== [], 'amount' => $periods === [] ? null : $sales['summary']['net_sales_amount'],
                        'orders_count' => $periods === [] ? null : $sales['summary']['orders_count']],
                    'checkout_collected' => $finance['checkout_collected'] ?? ['available' => false, 'amount' => null],
                    'new_debt' => $finance['new_debt'] ?? ['available' => false, 'amount' => null, 'purchase_count' => null],
                    'debt_collected' => $finance['debt_collected'] ?? ['available' => false, 'amount' => null, 'receipt_count' => null],
                    'return_debt_offset' => $finance['return_debt_offset'] ?? ['available' => false, 'amount' => null],
                ],
                'sites' => ['data' => $table, 'pagination' => ['page' => $page, 'last_page' => $lastPage, 'total' => $total, 'per_page' => 4],
                    'totals' => $operations['site_totals'], 'status_basis' => 'CURRENT_STATE'],
                'alerts' => ['pending_costs' => $pendingCosts, 'pending_reviews' => $operations['pending_reviews'],
                    'held_stock' => $operations['held_stock'],
                    'refund_outstanding' => $finance['refund_outstanding'] ?? ['available' => false, 'amount' => null, 'count' => null, 'preview' => null, 'return_only' => false]],
                'products' => $this->products($db, $sites, $sales, $operations, $sections, $periods !== []),
                'scope' => ['site_ids' => $sites, 'stock_available' => $sections['stock'], 'payments_available' => $sections['payments'],
                    'stock_unavailable_reason' => $stockCoverage ? null : 'UNPROVEN_STOCK_CUTOFF'],
            ];
            $fingerprint = $result;
            unset($fingerprint['operational_as_of']);
            $result['source_fingerprint'] = $this->canonical->hash(['dashboard' => $fingerprint,
                'sales' => $sales['manifest'], 'stock' => $stock['rows'], 'financial' => $finance['manifest'] ?? [],
                'costs' => $operations['pending_costs']['manifest']]);

            return $result;
        });
        $this->access->assertCurrent($actor, $sites, $sections);

        return $result;
    }

    /** @param list<string> $sites
     * @param  array<string,mixed>  $filters
     * @return array<string,mixed>
     */
    private function selection(Connection $db, array $sites, array $filters): array
    {
        $periods = $this->eligiblePeriods($db, $sites, $filters['as_of']);
        if ($filters['business_period_id'] !== null) {
            $periods->where('p.id', $filters['business_period_id']);
        }
        $period = $periods->orderByRaw("CASE WHEN p.status = 'ACTIVE' THEN 0 ELSE 1 END")->orderByDesc('p.start_date')->orderBy('p.id')
            ->first(['p.id', 'p.code', 'p.label', 'p.start_date', 'p.end_date', 'p.status']);
        abort_if($filters['business_period_id'] !== null && $period === null, 404);
        $site = $filters['site_id'] === null ? null : $db->table('sites')->where('id', $filters['site_id'])->first(['id', 'code', 'name']);

        return ['filters' => [...$filters, 'business_period_id' => $period?->id],
            'selected_site' => $site === null ? null : ['id' => $site->id, 'label' => $site->name, 'code' => $site->code, 'name' => $site->name],
            'selected_period' => $period === null ? null : (array) $period];
    }

    /** Only activated periods with a selected-site participant are selectable, including authorized history.
     * @param  list<string>  $sites
     */
    public function eligiblePeriods(Connection $db, array $sites, string $asOf): Builder
    {
        $time = CarbonImmutable::parse($asOf)->utc();

        return $db->table('business_periods as p')->whereNotIn('p.status', ['DRAFT', 'CANCELLED'])
            ->where('p.activated_at', '<=', $time->format('Y-m-d H:i:s.u'))
            ->where('p.start_date', '<=', $time->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d'))
            ->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('business_period_sites as ps')
                ->whereColumn('ps.business_period_id', 'p.id')->whereIn('ps.site_id', $sites));
    }

    /** @param list<string> $sites
     * @param  array<string,mixed>  $sales
     * @param  array<string,mixed>  $operations
     * @param  array<string,bool>  $sections
     * @return array<string,mixed>
     */
    private function products(Connection $db, array $sites, array $sales, array $operations, array $sections, bool $period): array
    {
        $products = [];
        foreach ($sales['rows'] as $row) {
            $id = $row['product']['id'];
            $products[$id] = [...$row['product'], 'sold_qty' => ReportMath::add($products[$id]['sold_qty'] ?? '0.000', $row['net_sold_qty'])];
        }
        foreach ($operations['stock_by_product'] as $id => $row) {
            $products[$id] = [...$row, 'sold_qty' => $products[$id]['sold_qty'] ?? '0.000'];
        }
        if ($sections['catalog'] && count($products) < 4) {
            foreach ($db->table('products')->where('is_active', true)->orderBy('code')->limit(4)->get(['id', 'code', 'name']) as $row) {
                $products[$row->id] ??= [...(array) $row, 'sold_qty' => '0.000'];
            }
        }
        uasort($products, fn (array $a, array $b): int => BigDecimal::of($b['sold_qty'])->compareTo($a['sold_qty'])
            ?: strcmp($a['code'], $b['code']) ?: strcmp($a['id'], $b['id']));
        $products = array_slice($products, 0, 4, true);
        $images = $sections['catalog'] ? $db->table('products')->whereIn('id', array_keys($products))->pluck('image_attachment_id', 'id')->all() : [];
        $items = [];
        foreach ($products as $id => $row) {
            $items[] = ['id' => $id, 'code' => $row['code'], 'name' => $row['name'],
                'image_url' => isset($images[$id]) ? '/api/office/v1/attachments/'.rawurlencode($images[$id]).'?site_id='.rawurlencode($sites[0]) : null,
                'sold_qty' => $period ? $row['sold_qty'] : null,
                'stock_qty' => $sections['stock'] ? ($operations['stock_by_product'][$id]['stock_qty'] ?? '0.000') : null];
        }

        return ['available' => true, 'items' => $items, 'sold_basis' => 'NET_SOLD_QUANTITY', 'stock_basis' => 'SITE_SELLABLE_AND_HOLD',
            'totals' => ['sold_qty' => $period ? $sales['summary']['net_sold_qty'] : null, 'stock_qty' => $operations['stock_total']]];
    }
}
