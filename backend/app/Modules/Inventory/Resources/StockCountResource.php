<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Resources;

use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Modules\Inventory\Services\StockCountObservations;
use App\Modules\Inventory\StockCountAccess;

final class StockCountResource
{
    public function __construct(private StockCountAccess $reads, private Access $access, private InventoryImageResource $images,
        private PhysicalCountResource $physical, private StockCountObservations $observations) {}

    /** @return array<string, mixed> */
    public function summary(User $actor, StockCount $count): array
    {
        $this->reads->count($actor, $count);
        $open = $count->shift->status === 'COUNTING';
        $allows = fn (string $permission): bool => $this->access->allows($actor, $permission, $count->site_id);
        $result = ['id' => $count->id, 'code' => $count->code, 'status' => $count->status, 'version' => $count->version,
            'site_id' => $count->site_id, 'site' => $count->site->only(['id', 'code', 'name']),
            'shift_id' => $count->shift_id, 'shift_version' => $count->shift->version, 'shift_status' => $count->shift->status,
            'business_period_id' => $count->business_period_id, 'period' => $count->period->only(['id', 'code', 'label']),
            'created_by' => $count->created_by, 'creator' => $count->creator->only(['id', 'name']),
            'started_at' => $count->started_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'cutoff_at' => $count->cutoff_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'cutoff_total_qty' => $count->cutoff_total_qty,
            'notes' => $count->notes,
            'permissions' => ['save' => $open && $count->status === 'DRAFT' && $allows('inventory.count'),
                'cancel' => $open && $count->status === 'DRAFT' && $allows('inventory.count'),
                'submit' => $open && $count->status === 'DRAFT' && $allows('shifts.close.request'),
                'approve' => $open && $count->status === 'SUBMITTED' && $allows('inventory.adjust'),
                'return' => $open && $count->status === 'SUBMITTED' && $allows('inventory.adjust'),
                'close' => $open && $count->status === 'APPROVED' && $allows('shifts.close'),
                'sales_view' => $allows('sales.view')]];
        if ($result['permissions']['sales_view']) {
            $result['cutoff_sales_qty'] = $count->cutoff_sales_qty;
            $result['cutoff_sales_amount'] = $count->cutoff_sales_amount;
        }
        $result += ['submitted_by' => $count->submitted_by, 'submitted_at' => $count->submitted_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'approved_by' => $count->approved_by, 'approved_at' => $count->approved_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'posted_by' => $count->posted_by, 'posted_at' => $count->posted_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'cancelled_by' => $count->cancelled_by, 'cancelled_at' => $count->cancelled_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'returned_by' => $count->returned_by, 'returned_at' => $count->returned_at?->utc()->format('Y-m-d\TH:i:s.u\Z')];
        $totals = $count->cutoff_totals;
        $result['recorded_waste_qty'] = $totals['recorded_waste_qty'] ?? '0.000';
        $result['movement_totals'] = array_filter($totals['movements'] ?? [], fn ($type) => $result['permissions']['sales_view'] || ! str_starts_with($type, 'SALE'), ARRAY_FILTER_USE_KEY);
        if ($result['permissions']['sales_view']) {
            $result['sales_count'] = $totals['sales_count'] ?? 0;
            if (($revenue = RevenueSnapshotResource::make($totals)) !== null) {
                $result['revenue_totals'] = $revenue;
            }
        }
        $result['return_reason'] = $count->return_reason;
        $result['cancel_reason'] = $count->cancel_reason;

        return $result;
    }

    /** @return array<string, mixed> */
    public function make(User $actor, StockCount $count): array
    {
        $result = $this->summary($actor, $count);
        $labels = array_column($count->cutoff_totals['book_rows'], null, 'line_no');
        $result['lines'] = $count->lines()->with(['wasteReason', 'adjustmentReason'])->orderBy('line_no')->get()->map(fn (StockCountLine $line): array => [
            'id' => $line->id, 'line_no' => $line->line_no, 'lot_id' => $line->lot_id, 'lot_code' => $labels[$line->line_no]['lot_code'],
            'product' => ['id' => $line->product_id, 'code' => $labels[$line->line_no]['product_code'], 'name' => $labels[$line->line_no]['product_name']], 'condition' => $line->condition,
            'book_qty' => $line->book_qty, 'actual_qty' => $line->actual_qty, 'new_waste_qty' => $line->new_waste_qty,
            'expected_qty' => $line->expected_qty, 'adjustment_qty' => $line->adjustment_qty,
            'waste_reason_id' => $line->waste_reason_id, 'adjustment_reason_id' => $line->adjustment_reason_id,
            'waste_reason' => $line->wasteReason?->only(['id', 'code', 'name']), 'adjustment_reason' => $line->adjustmentReason?->only(['id', 'code', 'name']),
            'verification_note' => $line->verification_note, 'notes' => $line->notes,
        ])->all();
        $result['attachment_ids'] = $count->attachment_ids;
        $result['physical_lots'] = $this->physical->make($actor, $count->site_id, $this->observations->rows($count), $count->cutoff_totals['book_rows']);
        $result['attachments'] = $this->images->make($actor, $count->attachment_ids, InventoryAttachments::STOCK_COUNT_IMAGE);

        return $result;
    }
}
