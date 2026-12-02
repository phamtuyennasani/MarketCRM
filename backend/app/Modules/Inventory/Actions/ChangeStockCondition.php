<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Models\StockConditionChange;
use App\Models\User;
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
use OverflowException;

final class ChangeStockCondition
{
    public function __construct(private CommandRunner $commands, private StockMutationLocks $locks, private PostStockEvent $stock,
        private StockCountAccess $reads, private InventoryAttachments $attachments, private AuditWriter $audit, private Clock $clock) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $data = StockMutationData::conditionChange($input);
        $context = new CommandContext($actor->id, 'inventory.condition-change.post', $requestKey, $data->siteId);
        try {
            return $this->commands->run($context, $data->payload(), function () use ($actor, $data, $context): array {
                $shift = $this->locks->scope($actor, $data->fromCondition === 'SELLABLE' ? 'hold.create' : 'hold.release', $data->siteId, $data->shiftId);
                $document = StockConditionChange::query()->create(['code' => $data->code ?? 'COND-'.Str::uuid(), 'site_id' => $shift->site_id,
                    'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'created_by' => $actor->id, 'posted_by' => $actor->id,
                    'posted_at' => $this->clock->now(), 'status' => 'POSTED', 'version' => 1, 'notes' => $data->notes,
                    'from_condition' => $data->fromCondition, 'to_condition' => $data->toCondition, 'reason' => $data->reason, 'total_qty' => $data->totalQty, 'attachment_ids' => $data->attachmentIds]);
                $this->attachments->claim($actor, $shift->site_id, InventoryAttachments::STOCK_CONDITION_IMAGE, $data->attachmentIds, 'STOCK_CONDITION_CHANGE', $document->id);
                $stock = $this->locks->stock($shift, array_column($data->lines, 'lot_id'), [$document->from_condition, $document->to_condition]);
                $movements = [];
                foreach ($data->lines as $index => $line) {
                    $qty = Quantity::of($line['qty']);
                    $from = Quantity::of($stock['qty'][$line['lot_id'].'|'.$document->from_condition]);
                    $to = Quantity::of($stock['qty'][$line['lot_id'].'|'.$document->to_condition]);
                    if ($from->compareTo($qty) < 0) {
                        throw new DomainError('STOCK_INSUFFICIENT', 'Không đủ số kg ở tình trạng nguồn.', 409, ['line_no' => $index + 1]);
                    }
                    try {
                        $after = $to->plus($qty)->toString();
                    } catch (OverflowException) {
                        throw ValidationException::withMessages(['lines.'.$index.'.qty' => 'Số dư tình trạng đích vượt giới hạn lưu.']);
                    }
                    $document->lines()->create(['site_id' => $shift->site_id, 'location_id' => $stock['location']->id, 'lot_id' => $line['lot_id'],
                        'product_id' => $stock['lots'][$line['lot_id']]->product_id, 'line_no' => $index + 1, 'qty' => $qty->toString(),
                        'from_before_qty' => $from->toString(), 'from_after_qty' => $from->minus($qty)->toString(), 'to_before_qty' => $to->toString(), 'to_after_qty' => $after, 'notes' => $line['notes']]);
                    $base = ['site_id' => $shift->site_id, 'location_id' => $stock['location']->id, 'lot_id' => $line['lot_id'], 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id];
                    $movements[] = [...$base, 'condition' => $document->from_condition, 'qty_delta' => $qty->negated()->toString()];
                    $movements[] = [...$base, 'condition' => $document->to_condition, 'qty_delta' => $qty->toString()];
                }
                $event = $this->stock->post($actor, 'CONDITION_CHANGE', 'STOCK_CONDITION_CHANGE', $document->id, $context->requestKey, $movements);
                $result = ['document_id' => $document->id, 'status' => $document->status, 'version' => $document->version, 'total_qty' => $document->total_qty,
                    'from_condition' => $document->from_condition, 'to_condition' => $document->to_condition, 'stock_event_id' => $event->id,
                    'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'posted_at' => $document->posted_at->format('Y-m-d\TH:i:s.u\Z')];
                $this->audit->record($context, 'inventory.condition-change.posted', after: $result, documentId: $document->id);

                return $result;
            }, fn (array $result) => $this->reads->document($actor, StockConditionChange::query()->whereKey($result['document_id'])->firstOrFail()));
        } catch (QueryException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062 && str_contains($error->getMessage(), 'stock_condition_changes_code_unique')) {
                throw ValidationException::withMessages(['code' => 'Mã chứng từ chuyển tình trạng đã tồn tại.']);
            }
            throw $error;
        }
    }
}
