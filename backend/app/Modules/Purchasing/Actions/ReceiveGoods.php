<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Models\Attachment;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\LotSalePriceSuggestion;
use App\Models\PurchasePlan;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockLocation;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Inventory\OpeningCatalog;
use App\Modules\Inventory\Services\CostDueDate;
use App\Modules\Inventory\Services\LotValuationRequests;
use App\Modules\Purchasing\Data\ReceiveGoodsData;
use App\Modules\Purchasing\Notifications\PurchasingNotifications;
use App\Modules\Purchasing\PurchasingAccess;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OverflowException;

final class ReceiveGoods
{
    public function __construct(private CommandRunner $commands, private Access $access, private PurchasingAccess $reads, private PostStockEvent $stock, private OpeningCatalog $catalog, private CostDueDate $dueDate, private PurchasingNotifications $notifications, private AuditWriter $audit, private Clock $clock, private LotValuationRequests $valuations) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $planId, string $requestKey, array $input): array
    {
        Validator::make(['plan_id' => $planId], ['plan_id' => ['required', 'uuid']])->validate();
        $data = ReceiveGoodsData::from($input);
        $context = new CommandContext($actor->id, 'purchasing.goods-receipt.receive', $requestKey, $data->siteId);
        try {
            return $this->commands->run($context, ['plan_id' => $planId, 'data' => $data->payload()], function () use ($actor, $planId, $data, $context): array {
                $this->access->authorize($actor, 'goods-receipts.create', $data->siteId);
                $site = Site::query()->whereKey($data->siteId)->lockForUpdate()->firstOrFail();
                if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
                    throw new DomainError('STOCK_SITE_NOT_READY', 'Điểm chưa sẵn sàng nhận hàng.');
                }
                $shift = Shift::query()->whereKey($data->shiftId)->where('site_id', $site->id)->lockForUpdate()->first();
                if (! $shift || $shift->status !== 'OPEN') {
                    throw new DomainError('SHIFT_CHANGED', 'Ca đã thay đổi hoặc đang kiểm kê. Giữ số cân và kiểm tra lại ca trước khi nhận.');
                }
                $plan = PurchasePlan::query()->whereKey($planId)->where('site_id', $site->id)->lockForUpdate()->firstOrFail();
                if ($plan->version !== $data->version) {
                    throw new DomainError('PURCHASE_PLAN_VERSION_CONFLICT', 'Phiếu đã có thay đổi hoặc lần nhận khác. Hãy kiểm tra lại số còn chờ.', 409, ['current_version' => $plan->version]);
                }
                if (! in_array($plan->status, ['SENT', 'PARTIAL'], true)) {
                    throw new DomainError('PURCHASE_PLAN_STATE_INVALID', 'Chỉ nhận phiếu đã gửi hoặc đang nhận một phần.');
                }
                $planLines = $plan->lines()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $catalogLines = [];
                $prepared = [];
                $hasDiscrepancy = false;
                foreach ($data->lines as $index => $line) {
                    $source = $planLines->get($line['purchase_plan_line_id']);
                    if (! $source) {
                        throw ValidationException::withMessages(['lines.'.$index.'.purchase_plan_line_id' => 'Dòng thực nhận không thuộc phiếu đang mở.']);
                    }
                    $remaining = Quantity::of($source->planned_qty)->minus(Quantity::of($source->received_qty));
                    if ($remaining->isNegative()) {
                        $remaining = Quantity::of('0');
                    }
                    $actual = Quantity::of($line['accepted_qty']);
                    $over = $actual->minus($remaining);
                    if ($over->isPositive() && $line['discrepancy_note'] === null) {
                        throw ValidationException::withMessages(['lines.'.$index.'.discrepancy_note' => 'Nhận vượt số còn chờ cần lý do đối chiếu nhà cung cấp.']);
                    }
                    if ($line['unit_cost'] !== null) {
                        $this->access->authorize($actor, 'costs.manage', $site->id);
                    }
                    try {
                        $newReceived = Quantity::of($source->received_qty)->plus($actual);
                    } catch (OverflowException) {
                        throw ValidationException::withMessages(['lines.'.$index.'.accepted_qty' => 'Tổng đã nhận của sản phẩm vượt giới hạn lưu.']);
                    }
                    $prepared[] = [...$line, 'source' => $source, 'remaining_before_qty' => $remaining->toString(), 'over_received_qty' => $over->isPositive() ? $over->toString() : '0.000', 'new_received_qty' => $newReceived->toString()];
                    $catalogLines[] = ['product_id' => $source->product_id, 'supplier_id' => $plan->supplier_id];
                    $hasDiscrepancy = $hasDiscrepancy || $actual->compareTo($remaining) !== 0;
                }
                $this->catalog->assertActiveNewLots($catalogLines);
                $attachments = Attachment::query()->whereIn('id', $data->attachmentIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                foreach ($data->attachmentIds as $index => $attachmentId) {
                    $attachment = $attachments->get($attachmentId);
                    if (! $attachment || $attachment->purpose !== 'GOODS_RECEIPT_IMAGE' || $attachment->site_id !== $site->id
                        || $attachment->owner_user_id !== $actor->id || DB::table('goods_receipt_attachments')->where('attachment_id', $attachmentId)->exists()) {
                        throw ValidationException::withMessages(['attachment_ids.'.$index => 'Ảnh phải do bạn tải tại điểm nhận và chưa dùng cho phiếu nhận khác.']);
                    }
                }
                $now = $this->clock->now();
                $terms = $this->dueDate->forReceipt($now, config('crm.supplier_cost_due_days'));
                $code = $data->code ?? 'NH-'.$now->setTimezone(new \DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12));
                $receipt = GoodsReceipt::query()->create(['code' => $code, 'purchase_plan_id' => $plan->id, 'site_id' => $site->id,
                    'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'received_by' => $actor->id,
                    'received_at' => $now, 'posted_at' => $now, 'status' => 'POSTED', 'receipt_channel' => 'FIELD', 'delivery_ref' => $data->deliveryRef,
                    'plan_version_before' => $plan->version, 'version' => 1,
                    'total_qty' => $data->totalQty, 'has_discrepancy' => $hasDiscrepancy, 'notes' => $data->notes]);
                $location = StockLocation::query()->firstOrCreate(['site_id' => $site->id], ['type' => 'SITE']);
                $location = StockLocation::query()->whereKey($location->id)->lockForUpdate()->firstOrFail();
                $movements = [];
                foreach ($prepared as $index => $line) {
                    $source = $line['source'];
                    $receivedLine = GoodsReceiptLine::query()->create(['goods_receipt_id' => $receipt->id, 'purchase_plan_id' => $plan->id,
                        'purchase_plan_line_id' => $source->id, 'product_id' => $source->product_id, 'line_no' => $index + 1, 'condition' => $line['condition'],
                        'accepted_qty' => $line['accepted_qty'], 'remaining_before_qty' => $line['remaining_before_qty'], 'over_received_qty' => $line['over_received_qty'], 'discrepancy_note' => $line['discrepancy_note']]);
                    $lot = Lot::query()->create(['lot_code' => 'LO-'.$now->setTimezone(new \DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12)),
                        'product_id' => $source->product_id, 'origin_type' => 'SUPPLIER_RECEIPT', 'opening_balance_id' => null,
                        'origin_receipt_line_id' => $receivedLine->id, 'supplier_id' => $plan->supplier_id, 'origin_received_at' => $now, 'fifo_at' => $now,
                        'fifo_date_estimated' => false, 'fifo_estimation_reason' => null, 'original_qty' => $line['accepted_qty'],
                        ...$terms, 'cost_status' => 'PENDING', 'version' => 1]);
                    if ($line['unit_cost'] !== null) {
                        $cost = LotCostVersion::query()->create(['lot_id' => $lot->id, 'unit_cost' => $line['unit_cost'], 'version' => 1,
                            'recorded_by' => $actor->id, 'recorded_at' => $now, 'reason' => 'Giá xác nhận tại phiếu nhận '.$receipt->code]);
                        $lot->fill(['current_cost_version_id' => $cost->id, 'cost_status' => 'KNOWN'])->save();
                        $this->valuations->recordWithinTransaction($lot, $cost);
                    }
                    if ($source->proposed_sale_price !== null) {
                        LotSalePriceSuggestion::query()->create(['lot_id' => $lot->id, 'site_id' => $site->id, 'suggested_price' => $source->proposed_sale_price,
                            'version' => 1, 'effective_at' => $now, 'changed_by' => $actor->id]);
                    }
                    $source->fill(['received_qty' => $line['new_received_qty']])->save();
                    $movements[] = ['site_id' => $site->id, 'location_id' => $location->id, 'lot_id' => $lot->id, 'condition' => $line['condition'],
                        'qty_delta' => $line['accepted_qty'], 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id];
                }
                foreach ($data->attachmentIds as $attachmentId) {
                    $receipt->attachments()->attach($attachmentId, ['created_at' => $now->format('Y-m-d H:i:s.u')]);
                }
                $complete = ! $plan->lines()->whereColumn('received_qty', '<', 'planned_qty')->exists();
                $plan->fill(['status' => $complete ? 'RECEIVED' : 'PARTIAL', 'version' => $plan->version + 1, 'completed_at' => $complete ? $now : null])->save();
                $event = $this->stock->post($actor, 'SUPPLIER_RECEIPT', 'GOODS_RECEIPT', $receipt->id, $context->requestKey, $movements);
                if ($hasDiscrepancy) {
                    $this->notifications->discrepancy($receipt);
                }
                if ($complete) {
                    $this->notifications->completed($plan);
                }
                $result = ['document_id' => $receipt->id, 'status' => 'POSTED', 'version' => 1, 'total_qty' => $data->totalQty,
                    'plan_id' => $plan->id, 'plan_status' => $plan->status, 'plan_version' => $plan->version, 'stock_event_id' => $event->id,
                    'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'posted_at' => $now->format('Y-m-d\TH:i:s.u\Z'), 'has_discrepancy' => $hasDiscrepancy];
                $this->audit->record($context, 'purchasing.goods-receipt.received', after: $result, documentId: $receipt->id);

                return $result;
            }, fn (array $result) => $this->reads->receipt($actor, GoodsReceipt::query()->whereKey($result['document_id'])->firstOrFail()));
        } catch (QueryException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062 && str_contains($error->getMessage(), 'goods_receipts_code_unique')) {
                throw ValidationException::withMessages(['code' => 'Mã phiếu nhận đã tồn tại.']);
            }
            if ((int) ($error->errorInfo[1] ?? 0) === 1062 && str_contains($error->getMessage(), 'goods_receipts_site_delivery_ref_unique')) {
                throw new DomainError('GOODS_RECEIPT_DELIVERY_REF_CONFLICT', 'Đợt giao hàng này đã được xác nhận nhập kho trước đó.', 409);
            }
            throw $error;
        }
    }
}
