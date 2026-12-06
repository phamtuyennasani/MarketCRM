<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Services;

use App\Models\User;
use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

final class StockReportData
{
    public const array FLOW_FIELDS = ['opening_posted_qty', 'supplier_received_qty', 'sales_out_qty', 'sale_void_in_qty', 'customer_return_in_qty',
        'transfer_out_qty', 'transfer_in_qty', 'transfer_return_in_qty', 'additional_transfer_out_qty', 'additional_transfer_in_qty',
        'waste_site_qty', 'waste_transit_qty', 'count_adjustment_qty', 'count_compensation_qty', 'admin_adjustment_qty', 'condition_in_qty', 'condition_out_qty', 'transit_in_qty', 'transit_out_qty'];

    public function __construct(private ReportSources $sources) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary:array<string, mixed>,rows:list<array<string,mixed>>,inventory:array<string,string>,waste:array<string,string>}
     */
    public function capture(Connection $db, array $filters, ?Closure $constrainEvents = null): array
    {
        $from = isset($filters['from_at']) ? self::sql($filters['from_at']) : '1000-01-01 00:00:00';
        $query = $this->base($db, $filters);
        if ($constrainEvents !== null) {
            $constrainEvents($query);
        }
        $siteNames = $db->table('sites')->whereIn('id', $filters['site_ids'])->pluck('name', 'id');
        $groups = $query->select(['m.location_id', 'm.location_type', 'm.lot_id', 'm.condition', 'p.site_id', 'p.transfer_id',
            'l.product_id', 'l.lot_code', 'l.fifo_at', 'pr.code as product_code', 'pr.name as product_name', 'e.type as event_type'])
            ->selectRaw('SUM(CASE WHEN e.posted_at < ? THEN m.qty_delta ELSE 0 END) AS opening_qty, SUM(CASE WHEN e.posted_at >= ? THEN m.qty_delta ELSE 0 END) AS delta_qty, SUM(m.qty_delta) AS closing_qty, SUM(CASE WHEN e.posted_at >= ? AND m.qty_delta > 0 THEN m.qty_delta ELSE 0 END) AS positive_qty, SUM(CASE WHEN e.posted_at >= ? AND m.qty_delta < 0 THEN -m.qty_delta ELSE 0 END) AS negative_qty', [$from, $from, $from, $from])
            ->groupBy('m.location_id', 'm.location_type', 'm.lot_id', 'm.condition', 'p.site_id', 'p.transfer_id', 'l.product_id', 'l.lot_code', 'l.fifo_at', 'pr.code', 'pr.name', 'e.type')
            ->orderBy('m.location_id')->orderBy('m.lot_id')->orderBy('m.condition')->get();
        $rows = [];
        foreach ($groups as $group) {
            $key = $group->location_id.'|'.$group->lot_id.'|'.$group->condition;
            $siteName = $group->site_id === null ? 'Đang chuyển' : $siteNames->get($group->site_id);
            $row = $rows[$key] ?? ['key' => $key, 'site_id' => $group->site_id, 'site_name' => $siteName,
                'location_id' => $group->location_id, 'location_type' => $group->location_type, 'transfer_id' => $group->transfer_id,
                'product' => ['id' => $group->product_id, 'code' => $group->product_code, 'name' => $group->product_name],
                'lot' => ['id' => $group->lot_id, 'lot_code' => $group->lot_code, 'fifo_at' => CarbonImmutable::parse($group->fifo_at, 'UTC')->format('Y-m-d\TH:i:s.u\Z')],
                'age_days' => $group->fifo_at > self::sql($filters['as_of']) ? 0 : (new \DateTimeImmutable($group->fifo_at, new \DateTimeZone('UTC')))->diff(new \DateTimeImmutable($filters['as_of']))->days,
                'condition' => $group->condition,
                ...array_fill_keys(['opening_qty', 'net_change_qty', 'closing_qty', ...self::FLOW_FIELDS], '0.000'), 'source_refs' => []];
            foreach (['opening_qty' => 'opening_qty', 'net_change_qty' => 'delta_qty', 'closing_qty' => 'closing_qty'] as $field => $source) {
                $row[$field] = ReportMath::add($row[$field], $group->{$source});
            }
            $positive = $group->positive_qty;
            $negative = $group->negative_qty;
            $field = match ($group->event_type) {
                'OPENING' => 'opening_posted_qty', 'SUPPLIER_RECEIPT' => 'supplier_received_qty',
                'SALE' => 'sales_out_qty', 'SALE_VOID' => 'sale_void_in_qty', 'SALE_RETURN' => 'customer_return_in_qty',
                'WASTE' => 'waste_site_qty', 'TRANSIT_WASTE' => 'waste_transit_qty',
                'COUNT_ADJUSTMENT' => 'count_adjustment_qty', 'COUNT_COMPENSATION' => 'count_compensation_qty',
                'ADMIN_STOCK_ADJUSTMENT' => 'admin_adjustment_qty',
                'CONDITION_CHANGE' => null,
                'TRANSFER_DISPATCH' => $group->location_type === 'SITE' ? 'transfer_out_qty' : 'transit_in_qty',
                'TRANSFER_RECEIPT' => $group->location_type === 'SITE' ? 'transfer_in_qty' : 'transit_out_qty',
                'TRANSFER_RETURN_RECEIPT' => $group->location_type === 'SITE' ? 'transfer_return_in_qty' : 'transit_out_qty',
                'TRANSFER_ADDITIONAL_DISPATCH' => $group->location_type === 'SITE' ? 'additional_transfer_out_qty' : 'transit_in_qty',
                'TRANSFER_ADDITIONAL_RECEIPT' => $group->location_type === 'SITE' ? 'additional_transfer_in_qty' : 'transit_out_qty',
                default => throw new DomainError('REPORT_STOCK_CLASSIFICATION_UNSUPPORTED', 'Có loại phát sinh kho chưa được phân loại.'),
            };
            if ($field !== null) {
                $value = in_array($field, ['sales_out_qty', 'transfer_out_qty', 'additional_transfer_out_qty', 'waste_site_qty', 'waste_transit_qty', 'transit_out_qty'], true)
                    ? $negative : (in_array($field, ['count_adjustment_qty', 'count_compensation_qty', 'admin_adjustment_qty'], true) ? $group->delta_qty : $positive);
                $row[$field] = ReportMath::add($row[$field], $value);
            } else {
                $row['condition_in_qty'] = ReportMath::add($row['condition_in_qty'], $positive);
                $row['condition_out_qty'] = ReportMath::add($row['condition_out_qty'], $negative);
            }
            $rows[$key] = $row;
        }
        $stock = ['sellable_qty' => '0.000', 'hold_qty' => '0.000', 'transit_qty' => '0.000', 'system_stock_qty' => '0.000', 'unverified_excess_qty' => '0.000'];
        $flows = array_fill_keys(['opening_qty', 'net_change_qty', 'closing_qty', ...self::FLOW_FIELDS], '0.000');
        $inventory = [];
        $waste = [];
        foreach ($rows as $row) {
            $field = $row['location_type'] === 'TRANSIT' ? 'transit_qty' : ($row['condition'] === 'HOLD' ? 'hold_qty' : 'sellable_qty');
            $stock[$field] = ReportMath::add($stock[$field], $row['closing_qty']);
            $stock['system_stock_qty'] = ReportMath::add($stock['system_stock_qty'], $row['closing_qty']);
            foreach (array_keys($flows) as $flow) {
                $flows[$flow] = ReportMath::add($flows[$flow], $row[$flow]);
            }
            $lot = $row['lot']['id'];
            $inventory[$lot] = ReportMath::add($inventory[$lot] ?? '0', $row['closing_qty']);
            $waste[$lot] = ReportMath::add($waste[$lot] ?? '0', ReportMath::add($row['waste_site_qty'], $row['waste_transit_qty']));
        }
        // Use original declaration minus links visible at this as_of, never today's cache.
        $excesses = $db->table('transfer_discrepancies as d')->join('lots as lot', 'lot.id', '=', 'd.lot_id')->join('transfer_receipt_lines as r', 'r.id', '=', 'd.transfer_receipt_line_id')
            ->join('transfer_receipts as h', 'h.id', '=', 'r.transfer_receipt_id')->where('d.type', 'EXCESS')->whereIn('d.destination_site_id', $filters['site_ids'])
            ->where('h.status', 'POSTED')->where('h.posted_at', '<=', self::sql($filters['as_of']))
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('d.product_id', $id))->when($filters['lot_id'] ?? null, fn ($q, $id) => $q->where('d.lot_id', $id))
            ->when($filters['supplier_id'] ?? null, fn ($q, $id) => $q->where('lot.supplier_id', $id))
            ->get(['d.id', 'd.declared_qty']);
        $resolvedByDiscrepancy = $excesses->isEmpty() ? collect() : $db->table('transfer_discrepancy_links as x')->join('transfer_compensation_postings as p', 'p.id', '=', 'x.source_document_id')
            ->join('stock_events as e', fn ($join) => $join->on('e.source_document_id', '=', 'p.id')->where('e.source_document_type', 'TRANSFER_COMPENSATION_POSTING'))
            ->whereIn('x.transfer_discrepancy_id', $excesses->pluck('id'))->where('x.type', 'COMPENSATION_RECEIPT')->where('e.posted_at', '<=', self::sql($filters['as_of']))
            ->groupBy('x.transfer_discrepancy_id')->selectRaw('x.transfer_discrepancy_id, SUM(x.qty) AS resolved_qty')->pluck('resolved_qty', 'transfer_discrepancy_id');
        foreach ($excesses as $excess) {
            $resolved = (string) $resolvedByDiscrepancy->get($excess->id, '0');
            $stock['unverified_excess_qty'] = ReportMath::add($stock['unverified_excess_qty'], ReportMath::add($excess->declared_qty, ReportMath::negate($resolved)));
        }

        return ['summary' => ['stock' => $stock, 'flows' => $flows], 'rows' => array_values($rows), 'inventory' => $inventory, 'waste' => $waste];
    }

    /** @param array<string, mixed> $filters */
    public function base(Connection $db, array $filters): Builder
    {
        return $db->table('stock_movements as m')->join('stock_events as e', 'e.id', '=', 'm.event_id')->join('stock_locations as p', 'p.id', '=', 'm.location_id')
            ->join('lots as l', 'l.id', '=', 'm.lot_id')->join('products as pr', 'pr.id', '=', 'l.product_id')->leftJoin('transfers as t', 't.id', '=', 'p.transfer_id')
            ->where(function ($q) use ($filters): void {
                $q->where(fn ($sites) => $sites->where('p.type', 'SITE')->whereIn('p.site_id', $filters['site_ids']))
                    ->orWhere(fn ($transit) => $transit->where('p.type', 'TRANSIT')->whereIn('t.source_site_id', $filters['site_ids'])->whereIn('t.destination_site_id', $filters['site_ids']));
            })->where('e.posted_at', '<=', self::sql($filters['as_of']))
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('l.product_id', $id))
            ->when($filters['lot_id'] ?? null, fn ($q, $id) => $q->where('m.lot_id', $id))
            ->when($filters['supplier_id'] ?? null, fn ($q, $id) => $q->where('l.supplier_id', $id))
            ->when($filters['condition'] ?? null, fn ($q, $condition) => $q->where('m.condition', $condition));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $row
     * @return list<array<string, mixed>>
     */
    public function sources(User $actor, Connection $db, array $filters, array $row): array
    {
        $events = $this->base($db, $filters)->where('m.location_id', $row['location_id'])->where('m.lot_id', $row['lot']['id'])->where('m.condition', $row['condition'])
            ->select(['e.id', 'e.type', 'e.source_document_type', 'e.source_document_id', 'e.posted_at', 'm.site_id'])->distinct()->orderBy('e.posted_at')->orderBy('e.id')->get();

        return array_values($events->map(fn ($event): array => $this->sources->make($actor, $event->source_document_type, $event->source_document_id,
            $event->site_id, CarbonImmutable::parse($event->posted_at, 'UTC')->format('Y-m-d\TH:i:s.u\Z'), $event->id))->all());
    }

    private static function sql(string $time): string
    {
        return str_replace(['T', 'Z'], [' ', ''], $time);
    }
}
