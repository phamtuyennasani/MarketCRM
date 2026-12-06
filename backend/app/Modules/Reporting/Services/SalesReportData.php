<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

final class SalesReportData
{
    /** @var array<string, \stdClass> */
    private array $siteLabels = [];

    /** @var array<string, \stdClass> */
    private array $productLabels = [];

    /** @var array<string, \stdClass> */
    private array $periodLabels = [];

    /** @var list<string> */
    private const array QUANTITIES = ['raw_sales_qty', 'sold_qty', 'void_qty', 'returned_qty', 'net_sold_qty', 'return_sellable_qty', 'return_hold_qty', 'return_destroy_qty'];

    /** @var list<string> */
    private const array AMOUNTS = ['raw_sales_amount', 'sales_amount', 'void_amount', 'void_effective_amount', 'return_amount', 'return_base_amount',
        'price_adjustment_amount', 'price_correction_delta', 'linked_void_delta', 'linked_return_delta', 'net_sales_amount'];

    public function __construct(private ReportSources $sources) {}

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>|null  $periods
     * @return array{summary:array<string, int|string>,rows:list<array<string,mixed>>,cogs:array<string,string>,manifest:list<array<string,mixed>>}
     */
    public function capture(User $actor, Connection $db, array $filters, ?array $periods, ?string $fromAt = null, ?string $committedAsOf = null, bool $includeSourceRefs = true): array
    {
        $rows = [];
        $orders = [];
        $cogs = [];
        $manifest = [];
        $this->siteLabels = $db->table('sites')->whereIn('id', $filters['site_ids'])->get()->keyBy('id')->all();
        $this->productLabels = $db->table('products')->get(['id', 'code', 'name'])->keyBy('id')->all();
        $this->periodLabels = $db->table('business_periods')->get(['id', 'code', 'label'])->keyBy('id')->all();
        $sales = $db->table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id');
        $sales = $this->dimensions($sales, $filters)->where('s.posted_at', '<=', self::sql($filters['as_of']))
            ->when($periods !== null, fn ($q) => $q->whereIn('s.business_period_id', $periods));
        if ($fromAt !== null) {
            $sales->where('s.posted_at', '>=', self::sql($fromAt));
        }
        if ($committedAsOf !== null) {
            $this->committed($sales, 's', ['sales.post'], $committedAsOf);
        }
        foreach ($sales->orderBy('i.id')->get(['i.*', 's.site_id', 's.business_period_id', 's.posted_at', 's.version as source_version']) as $entry) {
            $row = $this->row($rows, $db, $entry->site_id, $entry->business_period_id, $entry->product_id);
            $key = $row['key'];
            $row['raw_sales_qty'] = ReportMath::add($row['raw_sales_qty'], $entry->qty);
            $row['raw_sales_amount'] = ReportMath::add($row['raw_sales_amount'], $entry->line_amount, 0);
            $row['_orders'][$entry->sale_id] = true;
            $row['_cogs'][$entry->lot_id] = ReportMath::add($row['_cogs'][$entry->lot_id] ?? '0', $entry->qty);
            if ($includeSourceRefs) {
                $row['source_refs']['SALE|'.$entry->sale_id] = $this->sources->make($actor, 'SALE', $entry->sale_id, $entry->site_id, self::iso($entry->posted_at));
            }
            $rows[$key] = $row;
            $orders[$entry->sale_id] = true;
            $cogs[$entry->lot_id] = ReportMath::add($cogs[$entry->lot_id] ?? '0', $entry->qty);
            $manifest[] = ['type' => 'SALE_ITEM', 'id' => $entry->id, 'document_id' => $entry->sale_id,
                'lot_id' => $entry->lot_id, 'site_id' => $entry->site_id, 'business_period_id' => $entry->business_period_id,
                'qty' => $entry->qty, 'amount' => $entry->line_amount, 'version' => $entry->source_version, 'posted_at' => self::iso($entry->posted_at)];
        }
        $corrections = $db->table('sale_correction_lines as i')->join('sale_corrections as d', 'd.id', '=', 'i.sale_correction_id')->join('sales as s', 's.id', '=', 'i.sale_id');
        $corrections = $this->dimensions($corrections, $filters)->where('d.status', 'POSTED')->where('d.posted_at', '<=', self::sql($filters['as_of']))
            ->when($periods !== null, fn ($q) => $q->whereIn('d.business_period_id', $periods));
        if ($fromAt !== null) {
            $corrections->where('d.posted_at', '>=', self::sql($fromAt));
        }
        if ($committedAsOf !== null) {
            $this->committed($corrections, 'd', ['sales.void', 'sales.price-correction.post'], $committedAsOf);
        }
        foreach ($corrections->orderBy('i.id')->get(['i.*', 'd.site_id', 'd.business_period_id', 'd.posted_at', 'd.version as source_version']) as $entry) {
            $row = $this->row($rows, $db, $entry->site_id, $entry->business_period_id, $entry->product_id);
            if ($entry->correction_type === 'PRICE') {
                $row['price_correction_delta'] = ReportMath::add($row['price_correction_delta'], $entry->amount_delta, 0);
            } else {
                $row['void_qty'] = ReportMath::add($row['void_qty'], $entry->qty);
                $row['void_amount'] = ReportMath::add($row['void_amount'], $entry->allocated_original_amount, 0);
                $row['void_effective_amount'] = ReportMath::add($row['void_effective_amount'], $entry->effective_void_amount, 0);
                $row['linked_void_delta'] = ReportMath::add($row['linked_void_delta'], $entry->linked_void_delta, 0);
                unset($row['_orders'][$entry->sale_id], $orders[$entry->sale_id]);
                $row['_cogs'][$entry->lot_id] = ReportMath::add($row['_cogs'][$entry->lot_id] ?? '0', ReportMath::negate($entry->qty));
                $cogs[$entry->lot_id] = ReportMath::add($cogs[$entry->lot_id] ?? '0', ReportMath::negate($entry->qty));
            }
            if ($includeSourceRefs) {
                $row['source_refs']['CORRECTION|'.$entry->sale_correction_id] = $this->sources->make($actor, 'SALE_CORRECTION', $entry->sale_correction_id, $entry->site_id, self::iso($entry->posted_at));
            }
            $rows[$row['key']] = $row;
            $manifest[] = ['type' => $entry->correction_type, 'id' => $entry->id, 'document_id' => $entry->sale_correction_id,
                'lot_id' => $entry->lot_id, 'site_id' => $entry->site_id, 'business_period_id' => $entry->business_period_id,
                'qty' => $entry->qty, 'amount_delta' => $entry->amount_delta, 'allocated_original_amount' => $entry->allocated_original_amount,
                'effective_void_amount' => $entry->effective_void_amount, 'linked_void_delta' => $entry->linked_void_delta,
                'version' => $entry->source_version, 'posted_at' => self::iso($entry->posted_at)];
        }
        $returns = $db->table('sale_return_lines as i')->join('sale_returns as d', 'd.id', '=', 'i.sale_return_id')->join('sales as s', 's.id', '=', 'i.sale_id');
        $returns = $this->dimensions($returns, $filters)->where('d.status', 'POSTED')->where('d.posted_at', '<=', self::sql($filters['as_of']))
            ->when($periods !== null, fn ($q) => $q->whereIn('d.business_period_id', $periods));
        if ($fromAt !== null) {
            $returns->where('d.posted_at', '>=', self::sql($fromAt));
        }
        if ($committedAsOf !== null) {
            $this->committed($returns, 'd', ['sales.return.receive'], $committedAsOf);
        }
        foreach ($returns->orderBy('i.id')->get(['i.*', 'd.business_period_id', 'd.posted_at', 'd.version as source_version']) as $entry) {
            $row = $this->row($rows, $db, $entry->site_id, $entry->business_period_id, $entry->product_id);
            $row['returned_qty'] = ReportMath::add($row['returned_qty'], $entry->qty);
            $conditionKey = match ($entry->disposition) {
                'SELLABLE' => 'return_sellable_qty', 'DESTROY' => 'return_destroy_qty', default => 'return_hold_qty'
            };
            $row[$conditionKey] = ReportMath::add($row[$conditionKey], $entry->qty);
            $row['return_base_amount'] = ReportMath::add($row['return_base_amount'], $entry->allocated_return_amount, 0);
            $row['return_amount'] = ReportMath::add($row['return_amount'], $entry->effective_return_amount, 0);
            $row['linked_return_delta'] = ReportMath::add($row['linked_return_delta'], $entry->linked_revenue_delta, 0);
            $row['_cogs'][$entry->lot_id] = ReportMath::add($row['_cogs'][$entry->lot_id] ?? '0', ReportMath::negate($entry->qty));
            $cogs[$entry->lot_id] = ReportMath::add($cogs[$entry->lot_id] ?? '0', ReportMath::negate($entry->qty));
            if ($includeSourceRefs) {
                $row['source_refs']['RETURN|'.$entry->sale_return_id] = $this->sources->make($actor, 'SALE_RETURN', $entry->sale_return_id, $entry->site_id, self::iso($entry->posted_at));
            }
            $rows[$row['key']] = $row;
            $manifest[] = ['type' => 'RETURN', 'id' => $entry->id, 'document_id' => $entry->sale_return_id,
                'lot_id' => $entry->lot_id, 'site_id' => $entry->site_id, 'business_period_id' => $entry->business_period_id,
                'qty' => $entry->qty, 'disposition' => $entry->disposition, 'allocated_return_amount' => $entry->allocated_return_amount,
                'effective_return_amount' => $entry->effective_return_amount, 'linked_revenue_delta' => $entry->linked_revenue_delta,
                'version' => $entry->source_version, 'posted_at' => self::iso($entry->posted_at)];
        }
        $summary = [...array_fill_keys(self::QUANTITIES, '0.000'), ...array_fill_keys(self::AMOUNTS, '0')];
        foreach ($rows as &$row) {
            $row['orders_count'] = count($row['_orders']);
            $row['sold_qty'] = ReportMath::add($row['raw_sales_qty'], ReportMath::negate($row['void_qty']));
            $row['net_sold_qty'] = ReportMath::add($row['sold_qty'], ReportMath::negate($row['returned_qty']));
            $row['sales_amount'] = ReportMath::add($row['raw_sales_amount'], ReportMath::negate($row['void_amount'], 0), 0);
            $row['price_adjustment_amount'] = ReportMath::add($row['price_correction_delta'], $row['linked_void_delta'], 0);
            $row['net_sales_amount'] = ReportMath::add(ReportMath::add($row['sales_amount'], $row['price_adjustment_amount'], 0), ReportMath::negate($row['return_amount'], 0), 0);
            foreach (self::QUANTITIES as $field) {
                $summary[$field] = ReportMath::add($summary[$field], $row[$field]);
            }
            foreach (self::AMOUNTS as $field) {
                $summary[$field] = ReportMath::add($summary[$field], $row[$field], 0);
            }
            unset($row['_orders']);
            $row['source_refs'] = array_values($row['source_refs']);
        }
        unset($row);
        $summary['orders_count'] = count($orders);
        ksort($rows);

        return ['summary' => $summary, 'rows' => array_values($rows), 'cogs' => $cogs, 'manifest' => $manifest];
    }

    /** @param array<string, mixed> $filters */
    private function dimensions(Builder $query, array $filters): Builder
    {
        return $query->join('lots as l', 'l.id', '=', 'i.lot_id')->whereIn('s.site_id', $filters['site_ids'])
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('i.product_id', $id))
            ->when($filters['lot_id'] ?? null, fn ($q, $id) => $q->where('i.lot_id', $id))
            ->when($filters['supplier_id'] ?? null, fn ($q, $id) => $q->where('l.supplier_id', $id))
            ->when($filters['seller_id'] ?? null, fn ($q, $id) => $q->where('s.seller_id', $id))
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('s.customer_id', $id));
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function row(array $rows, Connection $db, string $site, string $period, string $product): array
    {
        $key = $site.'|'.$period.'|'.$product;
        if (isset($rows[$key])) {
            return $rows[$key];
        }
        $siteRow = $this->siteLabels[$site];
        $productRow = $this->productLabels[$product];
        $periodRow = $this->periodLabels[$period];

        return ['key' => $key, 'site_id' => $site, 'site_name' => $siteRow->name,
            'product' => ['id' => $product, 'code' => $productRow->code, 'name' => $productRow->name],
            'period' => ['id' => $period, 'code' => $periodRow->code, 'label' => $periodRow->label],
            ...array_fill_keys(self::QUANTITIES, '0.000'), ...array_fill_keys(self::AMOUNTS, '0'),
            '_orders' => [], '_cogs' => [], 'source_refs' => []];
    }

    private static function sql(string $time): string
    {
        return str_replace(['T', 'Z'], [' ', ''], $time);
    }

    private static function iso(string $time): string
    {
        return CarbonImmutable::parse($time, 'UTC')->format('Y-m-d\TH:i:s.u\Z');
    }

    /** B18 logical transaction visibility; existing B11 callers retain their contract.
     * @param  list<string>  $operations
     */
    private function committed(Builder $query, string $alias, array $operations, string $asOf): void
    {
        $query->whereExists(fn (Builder $claims): Builder => $claims->selectRaw('1')->from('request_results as report_claim')
            ->whereColumn('report_claim.result_reference', $alias.'.id')->whereColumn('report_claim.site_id', $alias.'.site_id')
            ->whereIn('report_claim.operation', $operations)->whereNotNull('report_claim.result_payload')->where('report_claim.posted_at', '<=', self::sql($asOf)));
    }
}
