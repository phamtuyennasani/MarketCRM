<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Resources;

use App\Models\StockConditionChange;
use App\Models\StockConditionChangeLine;
use App\Models\User;
use App\Models\WasteDocument;
use App\Models\WasteDocumentLine;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Modules\Inventory\StockCountAccess;

final class StockDocumentResource
{
    public function __construct(private StockCountAccess $reads, private InventoryImageResource $images) {}

    /** @return array<string, mixed> */
    public function summary(User $actor, WasteDocument|StockConditionChange $document): array
    {
        $this->reads->document($actor, $document);
        $result = ['id' => $document->id, 'code' => $document->code, 'status' => $document->status, 'version' => $document->version,
            'site_id' => $document->site_id, 'site' => $document->site->only(['id', 'code', 'name']),
            'shift_id' => $document->shift_id, 'business_period_id' => $document->business_period_id,
            'period' => $document->period->only(['id', 'code', 'label']), 'created_by' => $document->created_by,
            'posted_by' => $document->posted_by, 'posted_at' => $document->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'notes' => $document->notes, 'total_qty' => $document->total_qty];
        if ($document instanceof StockConditionChange) {
            $result += ['from_condition' => $document->from_condition, 'to_condition' => $document->to_condition, 'reason' => $document->reason];
        } else {
            $result['stock_count_id'] = $document->stock_count_id;
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function make(User $actor, WasteDocument|StockConditionChange $document): array
    {
        $result = $this->summary($actor, $document);
        $relations = $document instanceof WasteDocument ? ['product', 'lot', 'reason'] : ['product', 'lot'];
        $result['lines'] = $document->lines()->with($relations)->orderBy('line_no')->get()->map(function (WasteDocumentLine|StockConditionChangeLine $line): array {
            $row = ['id' => $line->id, 'line_no' => $line->line_no, 'lot_id' => $line->lot_id, 'lot_code' => $line->lot->lot_code,
                'product' => $line->product->only(['id', 'code', 'name']), 'qty' => $line->qty, 'notes' => $line->notes];
            if ($line instanceof WasteDocumentLine) {
                $row += ['condition' => $line->condition, 'reason_id' => $line->reason_id, 'reason' => $line->reason->only(['id', 'code', 'name']),
                    'before_qty' => $line->before_qty, 'after_qty' => $line->after_qty];
            } else {
                $row += ['from_before_qty' => $line->from_before_qty, 'from_after_qty' => $line->from_after_qty,
                    'to_before_qty' => $line->to_before_qty, 'to_after_qty' => $line->to_after_qty];
            }

            return $row;
        })->all();
        $result['attachment_ids'] = $document->attachment_ids;
        $purpose = $document instanceof WasteDocument ? ($document->stock_count_id ? InventoryAttachments::STOCK_COUNT_IMAGE : InventoryAttachments::WASTE_IMAGE) : InventoryAttachments::STOCK_CONDITION_IMAGE;
        $result['attachments'] = $this->images->make($actor, $document->attachment_ids, $purpose);

        return $result;
    }
}
