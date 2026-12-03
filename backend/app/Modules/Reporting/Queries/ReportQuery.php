<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Inventory\Services\LotCostSelector;
use App\Modules\Reporting\Data\ReportFilters;
use App\Modules\Reporting\ReportingAccess;
use App\Modules\Reporting\Resources\DashboardCharts;
use App\Modules\Reporting\Services\ReportCosting;
use App\Modules\Reporting\Services\ReportMath;
use App\Modules\Reporting\Services\SalesReportData;
use App\Modules\Reporting\Services\StockReportData;
use App\Modules\Reporting\Services\TransferReportData;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Illuminate\Database\Connection;
use Illuminate\Validation\ValidationException;

final class ReportQuery
{
    public function __construct(private ReportFilters $parser, private ReportingAccess $access, private ReadSnapshot $snapshot,
        private SalesReportData $sales, private StockReportData $stock, private TransferReportData $transfers,
        private LotCostSelector $costs, private ReportCosting $costing, private Clock $clock, private CanonicalPayload $payloads) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function read(User $actor, string $kind, array $input, bool $exportAll = false): array
    {
        $filters = $this->parser->parse($kind, $input);
        $scope = $this->access->scope($actor, $kind, $filters);
        $filters['site_ids'] = $scope['site_ids'];
        $dataAsOf = $this->clock->now()->format('Y-m-d\TH:i:s.u\Z');
        $result = $this->snapshot->run(function (Connection $db) use ($actor, $kind, $filters, $scope, $dataAsOf, $exportAll): array {
            [$periodIds, $periods] = $this->periods($db, $filters);
            $hasSales = in_array($kind, ['dashboard', 'sales', 'costs'], true);
            $sales = $hasSales ? $this->sales->capture($actor, $db, $filters, $periodIds) : ['summary' => [], 'rows' => [], 'cogs' => [], 'manifest' => []];
            $stockFilters = $filters;
            if ($kind === 'dashboard') {
                // Seller/customer are sales dimensions. Product/lot/supplier
                // remain common filters for the quantity and valuation panels.
                unset($stockFilters['seller_id'], $stockFilters['customer_id']);
            }
            $stock = $scope['stock_included'] ? $this->stock->capture($db, $stockFilters)
                : ['summary' => [], 'rows' => [], 'inventory' => [], 'waste' => []];
            $summary = [...$sales['summary'], ...$stock['summary']];
            $rows = in_array($kind, ['dashboard', 'sales'], true) ? $sales['rows'] : $stock['rows'];
            if ($kind === 'waste') {
                $rows = array_values(array_filter($rows, fn (array $row): bool => $row['waste_site_qty'] !== '0.000' || $row['waste_transit_qty'] !== '0.000'));
            }
            if ($kind === 'transfers') {
                $transfer = $this->transfers->capture($actor, $db, $filters);
                $rows = $transfer['rows'];
                $summary['transfers'] = $transfer['summary'];
            }
            $prices = [];
            if ($scope['costs_included']) {
                $lotIds = array_values(array_unique([...array_keys($sales['cogs']), ...array_keys($stock['inventory']), ...array_keys($stock['waste'])]));
                $prices = $this->costs->select($lotIds, $filters['cost_as_of']);
                $summary['costs'] = $this->costing->summary($sales['cogs'], $stock['inventory'], $stock['waste'], $prices, $summary['net_sales_amount'] ?? null);
                foreach ($rows as &$row) {
                    if (isset($row['_cogs'])) {
                        $amount = $this->costing->amount($row['_cogs'], $prices);
                        $row['costs'] = ['known_net_cogs_exact7' => $amount['known_exact7'], 'net_cogs_amount' => $amount['amount'],
                            'gross_profit_amount' => $amount['complete'] ? ReportMath::money(ReportMath::add($row['net_sales_amount'], ReportMath::negate($amount['known_exact7'], 7), 7)) : null,
                            'complete' => $amount['complete'], 'missing_sales_qty' => $amount['missing_qty']];
                    } elseif (isset($row['closing_qty'], $row['lot'])) {
                        $lot = $row['lot']['id'];
                        $inventory = $this->costing->amount([$lot => $row['closing_qty']], $prices);
                        $waste = $this->costing->amount([$lot => ReportMath::add($row['waste_site_qty'], $row['waste_transit_qty'])], $prices);
                        $row['costs'] = [...($prices[$lot] ?? []), 'inventory_value_exact7' => $inventory['complete'] ? $inventory['known_exact7'] : null,
                            'waste_cost_exact7' => $waste['complete'] ? $waste['known_exact7'] : null];
                    }
                }
                unset($row);
            }
            foreach ($rows as &$row) {
                unset($row['_cogs']);
            }
            unset($row);
            $sites = $this->sites($db, $scope['site_ids'], $periods);
            $required = count(array_filter($sites, fn (array $site): bool => ! in_array($site['state'], ['NOT_OPERATING', 'SKIPPED'], true)));
            $closed = count(array_filter($sites, fn (array $site): bool => $site['state'] === 'CLOSED'));
            $summary['closure'] = ['closed_sites' => $closed, 'required_sites' => $required, 'ratio_label' => $closed.'/'.$required,
                'status' => $required === 0 ? 'NO_OPERATING_SITES' : ($closed === $required ? 'COMPLETE' : 'INCOMPLETE')];
            $total = count($rows);
            $visible = $exportAll ? $rows : array_slice($rows, ($filters['page'] - 1) * $filters['per_page'], $filters['per_page']);
            if (! in_array($kind, ['dashboard', 'sales', 'transfers'], true)) {
                foreach ($visible as &$row) {
                    $row['source_refs'] = $this->stock->sources($actor, $db, $stockFilters, $row);
                }
                unset($row);
            }
            $result = ['kind' => $kind, 'filters' => $filters, 'data_as_of' => $dataAsOf, 'as_of' => $filters['as_of'], 'cost_as_of' => $filters['cost_as_of'],
                'scope' => array_intersect_key($scope, array_flip(['site_ids', 'mode', 'stock_included'])),
                'cost_scope' => ['included' => $scope['costs_included'], 'reason' => $scope['costs_included'] ? null : ($filters['include_costs'] ? 'INSUFFICIENT_SCOPE' : 'NOT_REQUESTED')],
                'summary' => $summary, 'rows' => $visible, 'pagination' => ['page' => $filters['page'], 'per_page' => $filters['per_page'], 'total' => $total,
                    'last_page' => max(1, (int) ceil($total / $filters['per_page']))], 'periods' => $periods, 'sites' => $sites,
                'rounding' => ['mode' => 'HALF_UP', 'scale' => 0, 'aggregation' => 'SUM_EXACT_THEN_ROUND']];
            if ($scope['costs_included']) {
                $result['cost_versions'] = array_values($prices);
            }
            if ($kind === 'dashboard') {
                $result['charts'] = DashboardCharts::sales($sales['rows'], $periods);
            }
            if ($exportAll) {
                $movements = $scope['stock_included'] ? $this->stock->base($db, $stockFilters)
                    ->orderBy('m.id')->limit(20001)->get(['m.id', 'm.event_id', 'm.site_id', 'm.location_id', 'm.location_type', 'm.lot_id', 'm.condition',
                        'm.qty_delta', 'm.shift_id', 'm.business_period_id', 'e.type as event_type', 'e.source_document_type', 'e.source_document_id', 'e.posted_at'])->map(fn ($row): array => (array) $row)->all() : [];
                if (count($movements) + count($sales['manifest']) > 20000) {
                    throw new DomainError('REPORT_EXPORT_LIMIT', 'Bản xuất có quá nhiều nguồn. Hãy chọn phạm vi thời gian hoặc sản phẩm hẹp hơn.', 422);
                }
                $manifest = ['schema' => 1, 'stock_movements' => $movements, 'sales_lines' => $sales['manifest'], 'cost_versions' => array_values($prices)];
                $result['_source_manifest'] = [...$manifest, 'source_fingerprint' => $this->payloads->hash($manifest)];
            }

            return $result;
        });
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0:list<string>|null,1:list<array<string, mixed>>}
     */
    private function periods(Connection $db, array $filters): array
    {
        $query = $db->table('business_periods')->orderBy('start_date')->orderBy('id');
        if (isset($filters['business_period_id'])) {
            $query->where('id', $filters['business_period_id']);
        } elseif (isset($filters['from_period_id'])) {
            $from = $db->table('business_periods')->where('id', $filters['from_period_id'])->first();
            $to = $db->table('business_periods')->where('id', $filters['to_period_id'])->first();
            if (! $from || ! $to || $from->start_date > $to->start_date) {
                throw ValidationException::withMessages(['to_period_id' => 'Khoảng kỳ không hợp lệ.']);
            }
            $query->whereBetween('start_date', [$from->start_date, $to->start_date]);
        }
        $rows = $query->get(['id', 'code', 'label', 'status', 'start_date', 'end_date'])->map(fn ($row): array => (array) $row)->all();
        if ($rows === [] && isset($filters['business_period_id'])) {
            throw ValidationException::withMessages(['business_period_id' => 'Không tìm thấy kỳ báo cáo.']);
        }

        return [$filters['period_mode'] === 'ALL' ? null : array_column($rows, 'id'), array_values($rows)];
    }

    /**
     * @param  list<string>  $ids
     * @param  list<array<string, mixed>>  $periods
     * @return list<array<string, mixed>>
     */
    private function sites(Connection $db, array $ids, array $periods): array
    {
        $result = [];
        $periodIds = array_column($periods, 'id');
        $participants = $db->table('business_period_sites')->whereIn('site_id', $ids)->whereIn('business_period_id', $periodIds)->get()
            ->keyBy(fn ($row): string => $row->business_period_id.'|'.$row->site_id);
        $shifts = $db->table('shifts')->whereIn('site_id', $ids)->whereIn('business_period_id', $periodIds)->get()
            ->keyBy(fn ($row): string => $row->business_period_id.'|'.$row->site_id);
        foreach ($db->table('sites')->whereIn('id', $ids)->orderBy('code')->get(['id', 'code', 'name']) as $site) {
            foreach ($periods as $period) {
                $participant = $participants->get($period['id'].'|'.$site->id);
                $shift = $shifts->get($period['id'].'|'.$site->id);
                $state = match (true) {
                    $participant === null || $participant->participation_status === 'NOT_OPERATING' => 'NOT_OPERATING',
                    $participant->participation_status === 'SKIPPED' => 'SKIPPED', $shift === null => 'NOT_OPEN', default => $shift->status,
                };
                $result[] = ['site_id' => $site->id, 'code' => $site->code, 'name' => $site->name, 'business_period_id' => $period['id'],
                    'state' => $state, 'shift_id' => $shift?->id];
            }
        }

        return $result;
    }
}
