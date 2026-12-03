<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;

final class TransferReportData
{
    public function __construct(private ReportSources $sources) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function capture(User $actor, Connection $db, array $filters): array
    {
        $asOf = str_replace(['T', 'Z'], [' ', ''], $filters['as_of']);
        $lines = $db->table('transfer_lines as l')->join('transfers as t', 't.id', '=', 'l.transfer_id')->join('lots as lot', 'lot.id', '=', 'l.lot_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')->whereNotNull('t.dispatched_at')->where('t.dispatched_at', '<=', $asOf)
            ->where(fn ($q) => $q->whereIn('t.source_site_id', $filters['site_ids'])->orWhereIn('t.destination_site_id', $filters['site_ids']))
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('l.product_id', $id))->when($filters['lot_id'] ?? null, fn ($q, $id) => $q->where('l.lot_id', $id))
            ->when($filters['supplier_id'] ?? null, fn ($q, $id) => $q->where('lot.supplier_id', $id))
            ->orderBy('t.dispatched_at')->orderBy('l.id')->get(['l.id', 'l.transfer_id', 'l.lot_id', 'l.product_id', 'l.planned_qty',
                't.code', 't.source_site_id', 't.destination_site_id', 't.dispatched_at', 'lot.lot_code', 'p.code as product_code', 'p.name as product_name']);
        $quantities = ['dispatched_qty', 'accepted_qty', 'additional_dispatched_qty', 'additional_received_qty', 'returned_qty', 'transit_waste_qty', 'transit_qty', 'short_qty', 'excess_qty'];
        $summary = array_fill_keys($quantities, '0.000');
        $transferIds = [];
        $rows = [];
        foreach ($lines as $line) {
            $row = ['key' => $line->id, 'transfer_id' => $line->transfer_id, 'code' => $line->code,
                'site_id' => $line->source_site_id, 'site_name' => $db->table('sites')->where('id', $line->source_site_id)->value('name'),
                'destination_site_id' => $line->destination_site_id, 'destination_site_name' => $db->table('sites')->where('id', $line->destination_site_id)->value('name'),
                'product' => ['id' => $line->product_id, 'code' => $line->product_code, 'name' => $line->product_name],
                'lot' => ['id' => $line->lot_id, 'lot_code' => $line->lot_code], 'planned_qty' => $line->planned_qty,
                ...array_fill_keys($quantities, '0.000'), 'source_refs' => []];
            $movements = $db->table('stock_movements as m')->join('stock_events as e', 'e.id', '=', 'm.event_id')
                ->join('stock_locations as p', 'p.id', '=', 'm.location_id')->where('p.type', 'TRANSIT')->where('p.transfer_id', $line->transfer_id)
                ->where('m.lot_id', $line->lot_id)->where('e.posted_at', '<=', $asOf)
                ->when($filters['from_at'] ?? null, fn ($q, $time) => $q->where('e.posted_at', '>=', str_replace(['T', 'Z'], [' ', ''], $time)))
                ->orderBy('e.posted_at')->orderBy('m.id')->get(['m.qty_delta', 'm.site_id', 'e.id', 'e.type', 'e.source_document_type', 'e.source_document_id', 'e.posted_at']);
            foreach ($movements as $movement) {
                $field = match ($movement->type) {
                    'TRANSFER_DISPATCH' => 'dispatched_qty', 'TRANSFER_ADDITIONAL_DISPATCH' => 'additional_dispatched_qty',
                    'TRANSFER_RECEIPT' => 'accepted_qty', 'TRANSFER_ADDITIONAL_RECEIPT' => 'additional_received_qty',
                    'TRANSFER_RETURN_RECEIPT' => 'returned_qty', 'TRANSIT_WASTE' => 'transit_waste_qty', default => null,
                };
                if ($field !== null) {
                    $positive = in_array($field, ['dispatched_qty', 'additional_dispatched_qty'], true);
                    $row[$field] = ReportMath::add($row[$field], $positive ? $movement->qty_delta : ReportMath::negate($movement->qty_delta));
                }
                $row['source_refs'][$movement->id] = $this->sources->make($actor, $movement->source_document_type, $movement->source_document_id,
                    $movement->site_id, CarbonImmutable::parse($movement->posted_at, 'UTC')->format('Y-m-d\TH:i:s.u\Z'), $movement->id);
            }
            // Physical transit is a point-in-time stock, not just this window's flow.
            $row['transit_qty'] = ReportMath::add('0', (string) $db->table('stock_movements as m')->join('stock_events as e', 'e.id', '=', 'm.event_id')
                ->join('stock_locations as p', 'p.id', '=', 'm.location_id')->where('p.type', 'TRANSIT')->where('p.transfer_id', $line->transfer_id)
                ->where('m.lot_id', $line->lot_id)->where('e.posted_at', '<=', $asOf)->sum('m.qty_delta'));
            foreach (['SHORT', 'EXCESS'] as $type) {
                $discrepancies = $db->table('transfer_discrepancies as d')->where('d.transfer_line_id', $line->id)->where('d.type', $type)
                    ->when($type === 'SHORT', fn ($q) => $q->join('transfer_inspection_lines as i', 'i.id', '=', 'd.transfer_inspection_line_id')
                        ->join('transfer_inspections as h', 'h.id', '=', 'i.transfer_inspection_id'),
                        fn ($q) => $q->join('transfer_receipt_lines as i', 'i.id', '=', 'd.transfer_receipt_line_id')->join('transfer_receipts as h', 'h.id', '=', 'i.transfer_receipt_id'))
                    ->where('h.posted_at', '<=', $asOf)->get(['d.id', 'd.declared_qty']);
                foreach ($discrepancies as $discrepancy) {
                    $links = $db->table('transfer_discrepancy_links')->where('transfer_discrepancy_id', $discrepancy->id)->get();
                    $remaining = $discrepancy->declared_qty;
                    foreach ($links as $link) {
                        $sourceType = match ($link->type) {
                            'RECEIVE_ADDITIONAL' => 'TRANSFER_RECEIPT', 'TRANSIT_WASTE' => 'TRANSFER_TRANSIT_WASTE',
                            'RETURN_TO_SOURCE' => 'TRANSFER_RETURN_RECEIPT', 'COMPENSATION_RECEIPT' => 'TRANSFER_COMPENSATION_POSTING', default => null
                        };
                        if ($sourceType !== null && $db->table('stock_events')->where('source_document_type', $sourceType)->where('source_document_id', $link->source_document_id)->where('posted_at', '<=', $asOf)->exists()) {
                            $remaining = ReportMath::add($remaining, ReportMath::negate($link->qty));
                        }
                    }
                    $field = $type === 'SHORT' ? 'short_qty' : 'excess_qty';
                    $row[$field] = ReportMath::add($row[$field], $remaining);
                }
            }
            $row['status'] = $row['short_qty'] !== '0.000' || $row['excess_qty'] !== '0.000' ? 'DISCREPANCY'
                : ($row['transit_qty'] === '0.000' ? 'COMPLETED' : 'IN_TRANSIT');
            $row['source_refs'] = array_values($row['source_refs']);
            foreach ($quantities as $field) {
                $summary[$field] = ReportMath::add($summary[$field], $row[$field]);
            }
            $transferIds[$line->transfer_id] = true;
            $rows[] = $row;
        }
        $summary['transfers_count'] = count($transferIds);

        return ['summary' => $summary, 'rows' => $rows];
    }
}
