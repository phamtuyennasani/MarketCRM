<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Resources;

use App\Models\ShiftCloseCostLot;
use App\Models\ShiftCloseSnapshot;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\StockCountAccess;

final class CloseReportResource
{
    public function __construct(private StockCountAccess $reads, private Access $access, private PhysicalCountResource $physical) {}

    /** @return array<string, mixed> */
    public function make(User $actor, ShiftCloseSnapshot $snapshot): array
    {
        $this->reads->document($actor, $snapshot);
        $salesView = $this->access->allows($actor, 'sales.view', $snapshot->site_id);
        $result = ['id' => $snapshot->id, 'version' => $snapshot->version, 'status' => 'CLOSED',
            'site_id' => $snapshot->site_id, 'site' => $snapshot->site->only(['id', 'code', 'name']),
            'shift_id' => $snapshot->shift_id, 'business_period_id' => $snapshot->business_period_id,
            'period' => $snapshot->period->only(['id', 'code', 'label']), 'stock_count_id' => $snapshot->stock_count_id,
            'stock_count_version' => $snapshot->stock_count_version, 'closed_by' => $snapshot->closed_by,
            'closer' => $snapshot->closer->only(['id', 'name']), 'closed_at' => $snapshot->closed_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'approved_by' => $snapshot->count->approved_by, 'approver' => $snapshot->count->approvedBy?->only(['id', 'name']),
            'approved_at' => $snapshot->count->approved_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'cutoff_at' => $snapshot->cutoff_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'cost_snapshot_at' => $snapshot->cost_snapshot_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'cutoff_total_qty' => $snapshot->cutoff_total_qty, 'actual_total_qty' => $snapshot->actual_total_qty,
            'new_waste_total_qty' => $snapshot->new_waste_total_qty, 'adjustment_total_qty' => $snapshot->adjustment_total_qty,
            'book_rows' => $this->rows($snapshot->book_rows), 'actual_rows' => $this->rows($snapshot->actual_rows),
            'physical_lots' => $this->physical->make($actor, $snapshot->site_id, $snapshot->physical_lots ?? [], $snapshot->book_rows),
            'permissions' => ['sales_view' => $salesView]];
        $totals = $snapshot->cutoff_totals;
        $result['recorded_waste_qty'] = $totals['recorded_waste_qty'] ?? '0.000';
        $result['movement_totals'] = array_filter($totals['movements'] ?? [], fn ($type) => $salesView || ! str_starts_with($type, 'SALE'), ARRAY_FILTER_USE_KEY);
        if ($salesView) {
            $result += ['cutoff_sales_qty' => $snapshot->cutoff_sales_qty, 'cutoff_sales_amount' => $snapshot->cutoff_sales_amount, 'sales_count' => $totals['sales_count'] ?? 0];
            if (($revenue = RevenueSnapshotResource::make($totals)) !== null) {
                $result['revenue_totals'] = $revenue;
            }
        }
        $labels = array_column($snapshot->book_rows, null, 'lot_id');
        $result['cost_lots'] = $snapshot->costLots()->orderBy('lot_id')->get()->map(fn (ShiftCloseCostLot $lot): array => [
            'lot_id' => $lot->lot_id, 'lot_code' => $labels[$lot->lot_id]['lot_code'],
            'product' => ['id' => $labels[$lot->lot_id]['product_id'], 'code' => $labels[$lot->lot_id]['product_code'], 'name' => $labels[$lot->lot_id]['product_name']],
            'cost_status' => $lot->cost_status, 'cost_version_id' => $lot->cost_version_id, 'cost_version_number' => $lot->cost_version_number,
            'cost_recorded_at' => $lot->cost_recorded_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
        ])->all();

        return $result;
    }

    /** @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function rows(array $rows): array
    {
        $allowed = array_flip(['line_no', 'lot_id', 'lot_code', 'product_id', 'product_code', 'product_name', 'condition', 'book_qty',
            'actual_qty', 'new_waste_qty', 'expected_qty', 'adjustment_qty', 'waste_reason_id', 'adjustment_reason_id', 'verification_note', 'notes']);

        return array_map(fn (array $row): array => array_intersect_key($row, $allowed), $rows);
    }
}
