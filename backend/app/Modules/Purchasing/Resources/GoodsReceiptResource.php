<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Resources;

use App\Models\Attachment;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Resources\LotResource;
use App\Modules\Purchasing\PurchasingAccess;

final class GoodsReceiptResource
{
    public function __construct(private PurchasingAccess $reads, private Access $access, private LotResource $lots) {}

    /** @return array<string, mixed> */
    public function summary(User $actor, GoodsReceipt $receipt): array
    {
        $this->reads->receipt($actor, $receipt);
        $result = ['id' => $receipt->id, 'code' => $receipt->code, 'status' => $receipt->status,
            'receipt_channel' => $receipt->receipt_channel ?? 'FIELD', 'delivery_ref' => $receipt->delivery_ref, 'version' => $receipt->version,
            'site_id' => $receipt->site_id, 'site' => $receipt->site->only(['id', 'code', 'name']),
            'plan_id' => $receipt->purchase_plan_id, 'plan' => ['id' => $receipt->plan->id, 'code' => $receipt->plan->code,
                'status' => $receipt->plan->status, 'version' => $receipt->plan->version, 'expected_date' => $receipt->plan->expected_date->format('Y-m-d')],
            'plan_version_before' => $receipt->plan_version_before, 'shift_id' => $receipt->shift_id, 'business_period_id' => $receipt->business_period_id,
            'received_by' => $receipt->received_by, 'received_at' => $receipt->received_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'posted_at' => $receipt->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'total_qty' => $receipt->total_qty,
            'has_discrepancy' => $receipt->has_discrepancy, 'notes' => $receipt->notes,
            'permissions' => ['suppliers_view' => $this->access->allows($actor, 'suppliers.view', $receipt->site_id),
                'costs_view' => $this->access->allows($actor, 'costs.view', $receipt->site_id)]];
        if ($result['permissions']['suppliers_view']) {
            $result['supplier_id'] = $receipt->plan->supplier_id;
            $result['supplier'] = $receipt->plan->supplier->only(['id', 'code', 'name']);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function make(User $actor, GoodsReceipt $receipt): array
    {
        $result = $this->summary($actor, $receipt);
        // Receipt permission grants its own line/lot projection. It does not grant
        // the stock query permission or access to other lots at this site.
        $result['lines'] = $receipt->lines()->with(['product', 'lot.product'])->orderBy('line_no')->get()->map(function (GoodsReceiptLine $line) use ($actor, $receipt): array {
            $row = ['id' => $line->id, 'line_no' => $line->line_no, 'purchase_plan_line_id' => $line->purchase_plan_line_id,
                'product_id' => $line->product_id, 'product' => $line->product->only(['id', 'code', 'name']),
                'condition' => $line->condition, 'accepted_qty' => $line->accepted_qty, 'remaining_before_qty' => $line->remaining_before_qty,
                'over_received_qty' => $line->over_received_qty, 'discrepancy_note' => $line->discrepancy_note];
            if ($line->lot !== null) {
                $row['lot'] = $this->lots->make($actor, $line->lot, $receipt->site_id);
            }

            return $row;
        })->all();
        $result['attachments'] = $receipt->attachments()->orderBy('attachments.id')->get()->map(fn (Attachment $attachment) => [
            'id' => $attachment->id, 'mime_type' => $attachment->getAttribute('mime_type'), 'size' => $attachment->getAttribute('size'),
            'url' => route('purchasing.receipt-images.show', ['attachment' => $attachment->id], false),
        ])->all();

        return $result;
    }
}
