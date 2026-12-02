<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Models\Reason;
use App\Models\User;
use App\Models\WasteDocument;
use App\Modules\Audit\AuditWriter;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Modules\Inventory\Data\StockMutationData;
use App\Modules\Inventory\Services\StockMutationLocks;
use App\Modules\Inventory\StockCountAccess;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PostWaste
{
    public function __construct(private CommandRunner $commands, private StockMutationLocks $locks, private PostStockEvent $stock,
        private StockCountAccess $reads, private InventoryAttachments $attachments, private AuditWriter $audit, private Clock $clock) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $data = StockMutationData::waste($input);
        $context = new CommandContext($actor->id, 'inventory.waste.post', $requestKey, $data->siteId);
        try {
            return $this->commands->run($context, $data->payload(), function () use ($actor, $data, $context): array {
                $shift = $this->locks->scope($actor, 'wastage.create', $data->siteId, $data->shiftId);
                $reasonIds = array_values(array_unique(array_column($data->lines, 'reason_id')));
                $reasons = Reason::query()->whereIn('id', $reasonIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                foreach ($data->lines as $index => $line) {
                    $reason = $reasons->get($line['reason_id']);
                    if (! $reason || ! $reason->is_active || $reason->type !== 'WASTE') {
                        throw ValidationException::withMessages(['lines.'.$index.'.reason_id' => 'Cần lý do hao hụt đang sử dụng.']);
                    }
                }
                $document = WasteDocument::query()->create(['code' => $data->code ?? 'WASTE-'.Str::uuid(), 'site_id' => $shift->site_id,
                    'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'created_by' => $actor->id, 'posted_by' => $actor->id,
                    'posted_at' => $this->clock->now(), 'status' => 'POSTED', 'version' => 1, 'notes' => $data->notes, 'total_qty' => $data->totalQty,
                    'stock_count_id' => null, 'stock_count_version' => null, 'attachment_ids' => $data->attachmentIds]);
                $this->attachments->claim($actor, $shift->site_id, InventoryAttachments::WASTE_IMAGE, $data->attachmentIds, 'WASTE_DOCUMENT', $document->id);
                $stock = $this->locks->stock($shift, array_column($data->lines, 'lot_id'), ['SELLABLE', 'HOLD']);
                $movements = [];
                foreach ($data->lines as $index => $line) {
                    $qty = Quantity::of($line['qty']);
                    $before = Quantity::of($stock['qty'][$line['lot_id'].'|'.$line['condition']]);
                    if ($before->compareTo($qty) < 0) {
                        throw new DomainError('STOCK_INSUFFICIENT', 'Không đủ số kg của lô ở tình trạng ghi hao hụt.', 409, ['line_no' => $index + 1]);
                    }
                    $document->lines()->create(['site_id' => $shift->site_id, 'location_id' => $stock['location']->id, 'lot_id' => $line['lot_id'],
                        'product_id' => $stock['lots'][$line['lot_id']]->product_id, 'line_no' => $index + 1, 'condition' => $line['condition'], 'qty' => $qty->toString(),
                        'before_qty' => $before->toString(), 'after_qty' => $before->minus($qty)->toString(), 'reason_id' => $line['reason_id'], 'stock_count_line_id' => null, 'notes' => $line['notes']]);
                    $movements[] = ['site_id' => $shift->site_id, 'location_id' => $stock['location']->id, 'lot_id' => $line['lot_id'],
                        'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'condition' => $line['condition'], 'qty_delta' => $qty->negated()->toString()];
                }
                $event = $this->stock->post($actor, 'WASTE', 'WASTE_DOCUMENT', $document->id, $context->requestKey, $movements);
                $result = ['document_id' => $document->id, 'status' => $document->status, 'version' => $document->version, 'total_qty' => $document->total_qty,
                    'stock_event_id' => $event->id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'posted_at' => $document->posted_at->format('Y-m-d\TH:i:s.u\Z')];
                $this->audit->record($context, 'inventory.waste.posted', after: $result, documentId: $document->id);

                return $result;
            }, fn (array $result) => $this->reads->document($actor, WasteDocument::query()->whereKey($result['document_id'])->firstOrFail()));
        } catch (QueryException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062 && str_contains($error->getMessage(), 'waste_documents_code_unique')) {
                throw ValidationException::withMessages(['code' => 'Mã chứng từ hao hụt đã tồn tại.']);
            }
            throw $error;
        }
    }
}
