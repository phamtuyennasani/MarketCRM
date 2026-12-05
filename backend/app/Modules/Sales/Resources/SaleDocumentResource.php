<?php

declare(strict_types=1);

namespace App\Modules\Sales\Resources;

use App\Models\Attachment;
use App\Models\SaleCorrection;
use App\Models\SaleCorrectionLine;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Sales\Attachments\SaleReturnAttachments;
use App\Modules\Sales\Queries\SaleReturnFinancialStatus;
use App\Modules\Sales\SalesAccess;

final class SaleDocumentResource
{
    public function __construct(private SalesAccess $reads, private Access $access, private SaleReturnAttachments $images) {}

    /** @return array<string, mixed> */
    public function summary(User $actor, SaleReturn|SaleCorrection $document): array
    {
        $this->reads->site($actor, $document->site_id);
        $sale = $document->sale;
        $result = ['id' => $document->id, 'code' => $document->code, 'type' => $document instanceof SaleReturn ? 'RETURN' : $document->type,
            'status' => $document->status, 'version' => $document->version, 'site_id' => $document->site_id,
            'site' => $document->site->only(['id', 'code', 'name']), 'sale_id' => $sale->id,
            'source_sale' => ['id' => $sale->id, 'code' => $sale->code, 'shift_id' => $sale->shift_id, 'business_period_id' => $sale->business_period_id,
                'period' => $sale->period->only(['id', 'code', 'label']), 'sale_kind' => $sale->sale_kind, 'posted_at' => $sale->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z')],
            'shift_id' => $document->shift_id, 'business_period_id' => $document->business_period_id,
            'period' => $document->period->only(['id', 'code', 'label']), 'created_by' => $document->created_by,
            'creator' => $document->creator->only(['id', 'name']), 'posted_by' => $document->posted_by,
            'poster' => $document->poster->only(['id', 'name']), 'posted_at' => $document->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'reason' => $document->reason, 'notes' => $document->notes];
        if ($this->access->allows($actor, 'customers.view', $document->site_id)) {
            $result['source_sale']['customer_id'] = $sale->customer_id;
            $result['source_sale']['customer'] = $sale->customer?->only(['id', 'code', 'name', 'type']);
        }
        if ($document instanceof SaleReturn) {
            $result += ['total_qty' => $document->total_qty, 'total_original_amount' => $document->total_original_amount,
                'total_effective_amount' => $document->total_effective_amount, 'price_reversal_delta' => $document->price_reversal_delta,
                'financial_status' => $document->financial_status];
            $effectiveStatus = app(SaleReturnFinancialStatus::class)->inSnapshot($actor, $document->id, $document->site_id);
            if ($effectiveStatus !== null) {
                $result['effective_financial_status'] = $effectiveStatus;
            }
        } else {
            $result += ['affected_qty' => $document->affected_qty, 'total_revenue_delta' => $document->total_revenue_delta,
                'base_void_amount' => $document->base_void_amount, 'effective_void_amount' => $document->effective_void_amount,
                'linked_void_delta' => $document->linked_void_delta, 'confirmed_not_delivered' => $document->confirmed_not_delivered,
                'approved_by' => $document->approved_by, 'approved_at' => $document->approved_at?->utc()->format('Y-m-d\TH:i:s.u\Z')];
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function make(User $actor, SaleReturn|SaleCorrection $document): array
    {
        $result = $this->summary($actor, $document);
        $result['lines'] = $document->lines()->with(['product', 'lot'])->orderBy('line_no')->get()->map(function (SaleReturnLine|SaleCorrectionLine $line) use ($document): array {
            $base = ['id' => $line->id, 'line_no' => $line->line_no, 'sale_item_id' => $line->sale_item_id, 'lot_id' => $line->lot_id,
                'lot_code' => $line->lot->lot_code, 'product' => $line->product->only(['id', 'code', 'name'])];
            if ($line instanceof SaleReturnLine) {
                return [...$base, ...$line->only(['disposition', 'condition', 'qty', 'original_returned_qty_before', 'original_returned_qty_after',
                    'price_basis_id', 'basis_consumed_before', 'basis_consumed_after', 'allocated_return_amount', 'effective_return_amount',
                    'linked_revenue_delta', 'waste_reason_id', 'notes']), 'waste_reason' => $line->wasteReason?->only(['id', 'code', 'name'])];
            }
            if ($document instanceof SaleCorrection && $document->type === 'VOID') {
                return [...$base, ...$line->only(['qty', 'allocated_original_amount', 'effective_void_amount', 'linked_void_delta', 'price_basis_id'])];
            }

            return [...$base, 'sale_group_id' => $line->sale_group_id, ...$line->only(['basis_version', 'previous_basis_id', 'returned_qty_at_basis', 'eligible_qty',
                'original_returned_amount_at_basis', 'effective_remaining_before', 'target_remaining_amount', 'new_unit_price', 'exact_amount', 'rounding_allocation', 'amount_delta'])];
        })->all();
        if ($document instanceof SaleReturn) {
            $result['attachment_ids'] = $document->attachment_ids;
            $result['attachments'] = [];
            foreach ($document->attachment_ids as $id) {
                $image = Attachment::query()->findOrFail($id);
                abort_unless($this->images->view($actor, $image), 403);
                $result['attachments'][] = ['id' => $image->id, 'mime_type' => $image->mime_type, 'size' => $image->size,
                    'url' => route('sales.sale-return-images.show', ['attachment' => $image->id], false)];
            }
        } else {
            $result['groups'] = array_map(fn (array $group): array => array_intersect_key($group,
                array_flip(['sale_group_id', 'remaining_qty', 'confirmed_amount', 'new_unit_price', 'rounding_rule'])), $document->groups_snapshot);
        }

        return $result;
    }
}
