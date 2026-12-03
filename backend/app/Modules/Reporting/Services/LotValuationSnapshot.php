<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Services;

use App\Models\LotCostVersion;
use App\Support\Commands\CanonicalPayload;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Internal system snapshot; public reports apply their own site/field authorization. */
final class LotValuationSnapshot
{
    public function __construct(private LedgerClassification $classification, private CanonicalPayload $payloads) {}

    /**
     * Caller owns the report transaction. The version is explicit, even for an older job.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, int|string>, source_fingerprint: string}
     */
    public function capture(string $lotId, string $costVersionId, string $dataAsOf, string $connection = 'mysql_report'): array
    {
        $db = DB::connection($connection);
        if (! $db->getPdo()->inTransaction()) {
            throw new LogicException('Lot valuation requires the caller read snapshot.');
        }
        $cost = LotCostVersion::on($connection)->where('lot_id', $lotId)->whereKey($costVersionId)->firstOrFail();
        $rows = [];
        $totals = ['schema' => 1, 'sellable_qty' => '0.000', 'hold_qty' => '0.000', 'transit_qty' => '0.000',
            'system_stock_qty' => '0.000', 'net_cogs_qty' => '0.000', 'waste_site_qty' => '0.000', 'waste_transit_qty' => '0.000',
            'inventory_value_exact7' => '0.0000000', 'net_cogs_exact7' => '0.0000000', 'waste_cost_exact7' => '0.0000000'];
        $movements = $db->table('stock_movements as m')->join('stock_events as e', 'e.id', '=', 'm.event_id')
            ->where('m.lot_id', $lotId)->where('e.posted_at', '<=', str_replace(['T', 'Z'], [' ', ''], $dataAsOf))
            ->orderBy('e.posted_at')->orderBy('e.id')->orderBy('m.line_no')
            ->get(['m.id as movement_id', 'm.event_id', 'm.lot_id', 'm.site_id', 'm.location_id', 'm.location_type', 'm.condition',
                'm.shift_id', 'm.business_period_id', 'm.qty_delta', 'e.type as event_type', 'e.source_document_type', 'e.source_document_id', 'e.posted_at']);
        foreach ($movements as $movement) {
            $row = (array) $movement;
            $row['posted_at'] = CarbonImmutable::parse($row['posted_at'], 'UTC')->format('Y-m-d\TH:i:s.u\Z');
            $row['qty_delta'] = ReportMath::add('0', $row['qty_delta']);
            $row['classification'] = $this->classification->classify($row);
            $row['exact_amount7'] = ReportMath::product($row['qty_delta'], $cost->unit_cost);
            $rows[] = $row;
            $quantityKey = $row['location_type'] === 'TRANSIT' ? 'transit_qty' : ($row['condition'] === 'HOLD' ? 'hold_qty' : 'sellable_qty');
            $totals[$quantityKey] = ReportMath::add($totals[$quantityKey], $row['qty_delta']);
            $totals['system_stock_qty'] = ReportMath::add($totals['system_stock_qty'], $row['qty_delta']);
            $totals['inventory_value_exact7'] = ReportMath::add($totals['inventory_value_exact7'], $row['exact_amount7'], 7);
            if (in_array($row['event_type'], ['SALE', 'SALE_VOID', 'SALE_RETURN'], true)) {
                $totals['net_cogs_qty'] = ReportMath::add($totals['net_cogs_qty'], ReportMath::negate($row['qty_delta']));
                $totals['net_cogs_exact7'] = ReportMath::add($totals['net_cogs_exact7'], ReportMath::negate($row['exact_amount7'], 7), 7);
            }
            if (in_array($row['classification'], ['WASTE_SITE', 'WASTE_TRANSIT'], true)) {
                $key = $row['classification'] === 'WASTE_SITE' ? 'waste_site_qty' : 'waste_transit_qty';
                $totals[$key] = ReportMath::add($totals[$key], ReportMath::negate($row['qty_delta']));
                $totals['waste_cost_exact7'] = ReportMath::add($totals['waste_cost_exact7'], ReportMath::negate($row['exact_amount7'], 7), 7);
            }
        }

        return ['rows' => $rows, 'totals' => $totals, 'source_fingerprint' => $this->payloads->hash([
            'lot_id' => $lotId, 'cost_version_id' => $cost->id, 'data_as_of' => $dataAsOf, 'unit_cost' => $cost->unit_cost, 'rows' => $rows, 'totals' => $totals])];
    }
}
