<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\LotSalePriceSuggestion;
use App\Models\PurchasePlan;
use App\Models\PurchasePlanLine;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Identity\StaffSitePolicy;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Inventory\OpeningCatalog;
use App\Modules\Inventory\Services\CostDueDate;
use App\Modules\Inventory\Services\LotValuationRequests;
use App\Modules\Purchasing\Notifications\PurchasingNotifications;
use App\Modules\Purchasing\PurchasingAccess;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Decimal\Quantity;
use App\Support\Decimal\UnitPrice;
use App\Support\Errors\DomainError;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

/**
 * Office Admin direct goods receipt: creates and posts a goods receipt without
 * requiring an open POS shift, and also allows confirming an existing purchase plan
 * from the office channel while preventing CRM-Flutter duplicate receipts.
 */
final class PostAdminDirectReceipt
{
    public const string OPERATION = 'purchasing.admin-receipt.post';

    public const string RECEIVE_PLAN_OPERATION = 'purchasing.admin-plan-receipt.post';

    public function __construct(
        private CommandRunner $commands,
        private Access $access,
        private PurchasingAccess $reads,
        private StaffSitePolicy $staffSitePolicy,
        private PostStockEvent $stock,
        private OpeningCatalog $catalog,
        private CostDueDate $dueDate,
        private PurchasingNotifications $notifications,
        private AuditWriter $audit,
        private Clock $clock,
        private LotValuationRequests $valuations,
    ) {}

    /**
     * Direct Admin receipt: creates a linked RECEIVED PurchasePlan + GoodsReceipt + Lots + StockEvent atomically.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $data = $this->validateDirect($input);
        $context = new CommandContext($actor->id, self::OPERATION, $requestKey, $data['site_id']);

        try {
            return $this->commands->run($context, $data, function () use ($actor, $data, $context): array {
                $this->authorizeAdmin($actor, $data['site_id']);
                $site = $this->lockReadySite($data['site_id']);
                $supplier = Supplier::query()->whereKey($data['supplier_id'])->first();
                if (! $supplier || ! $supplier->is_active) {
                    throw ValidationException::withMessages(['supplier_id' => 'Nhà cung cấp không hoạt động hoặc không tồn tại.']);
                }
                $catalogLines = [];
                foreach ($data['lines'] as $line) {
                    if ($line['unit_cost'] !== null) {
                        $this->access->authorize($actor, 'costs.manage', $site->id);
                    }
                    $catalogLines[] = ['product_id' => $line['product_id'], 'supplier_id' => $supplier->id];
                }
                $this->catalog->assertActiveNewLots($catalogLines);

                $now = $this->clock->now();
                $localDate = $data['received_date'] ?? $now->setTimezone(new DateTimeZone(config('crm.business_timezone', 'Asia/Ho_Chi_Minh')))->format('Y-m-d');
                $planCode = 'PN-ADM-'.$now->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -10));
                $plan = PurchasePlan::query()->create([
                    'code' => $planCode,
                    'supplier_id' => $supplier->id,
                    'site_id' => $site->id,
                    'expected_date' => $localDate,
                    'status' => 'RECEIVED',
                    'notes' => $data['notes'],
                    'version' => 1,
                    'created_by' => $actor->id,
                    'sent_by' => $actor->id,
                    'sent_at' => $now,
                    'completed_at' => $now,
                ]);
                $receiptCode = $data['code'] ?? 'NH-'.$now->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12));
                $receipt = GoodsReceipt::query()->create([
                    'code' => $receiptCode,
                    'purchase_plan_id' => $plan->id,
                    'site_id' => $site->id,
                    'shift_id' => null,
                    'business_period_id' => null,
                    'received_by' => $actor->id,
                    'received_at' => $now,
                    'posted_at' => $now,
                    'status' => 'POSTED',
                    'receipt_channel' => 'OFFICE',
                    'delivery_ref' => $data['delivery_ref'],
                    'plan_version_before' => 1,
                    'version' => 1,
                    'total_qty' => $data['total_qty'],
                    'has_discrepancy' => false,
                    'notes' => $data['notes'],
                ]);
                $location = StockLocation::query()->firstOrCreate(['site_id' => $site->id], ['type' => 'SITE']);
                $location = StockLocation::query()->whereKey($location->id)->lockForUpdate()->firstOrFail();
                $terms = $this->dueDate->forReceipt($now, config('crm.supplier_cost_due_days'));
                $movements = [];
                $lotIds = [];
                foreach ($data['lines'] as $index => $line) {
                    $planLine = PurchasePlanLine::query()->create([
                        'purchase_plan_id' => $plan->id,
                        'product_id' => $line['product_id'],
                        'line_no' => $index + 1,
                        'expected_date' => $localDate,
                        'planned_qty' => $line['accepted_qty'],
                        'received_qty' => $line['accepted_qty'],
                        'optional_expected_cost' => $line['unit_cost'],
                        'proposed_sale_price' => $line['suggested_sale_price'],
                        'notes' => $line['notes'],
                    ]);
                    $receivedLine = GoodsReceiptLine::query()->create([
                        'goods_receipt_id' => $receipt->id,
                        'purchase_plan_id' => $plan->id,
                        'purchase_plan_line_id' => $planLine->id,
                        'product_id' => $line['product_id'],
                        'line_no' => $index + 1,
                        'condition' => $line['condition'],
                        'accepted_qty' => $line['accepted_qty'],
                        'remaining_before_qty' => $line['accepted_qty'],
                        'over_received_qty' => '0.000',
                        'discrepancy_note' => null,
                    ]);
                    $lot = $this->createLotAndPrices($actor, $site, $supplier->id, $receipt, $receivedLine, $line, $now, $terms);
                    $lotIds[] = $lot->id;
                    $movements[] = [
                        'site_id' => $site->id, 'location_id' => $location->id, 'lot_id' => $lot->id,
                        'condition' => $line['condition'], 'qty_delta' => $line['accepted_qty'],
                        'shift_id' => null, 'business_period_id' => null,
                    ];
                }
                $event = $this->stock->post($actor, 'SUPPLIER_RECEIPT', 'GOODS_RECEIPT', $receipt->id, $context->requestKey, $movements);
                $result = [
                    'document_id' => $receipt->id, 'code' => $receipt->code, 'status' => 'POSTED',
                    'receipt_channel' => 'OFFICE', 'delivery_ref' => $receipt->delivery_ref,
                    'version' => 1, 'total_qty' => $data['total_qty'], 'plan_id' => $plan->id,
                    'plan_status' => $plan->status, 'plan_version' => $plan->version,
                    'lot_ids' => $lotIds, 'stock_event_id' => $event->id,
                    'shift_id' => null, 'business_period_id' => null,
                    'posted_at' => $now->format('Y-m-d\TH:i:s.u\Z'),
                ];
                $this->audit->record($context, self::OPERATION, after: $result, documentId: $receipt->id);

                return $result;
            }, fn (array $result) => $this->reads->receipt($actor, GoodsReceipt::query()->whereKey($result['document_id'])->firstOrFail()));
        } catch (QueryException $error) {
            $this->rethrowUnique($error);
        }
    }

    /**
     * Confirm receipt of an existing SENT/PARTIAL PurchasePlan directly from Admin CRM without requiring a POS shift.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function receivePlan(User $actor, string $planId, string $requestKey, array $input): array
    {
        Validator::make(['plan_id' => $planId], ['plan_id' => ['required', 'uuid']])->validate();
        $data = $this->validatePlanReceipt($input);
        $context = new CommandContext($actor->id, self::RECEIVE_PLAN_OPERATION, $requestKey, $data['site_id']);

        try {
            return $this->commands->run($context, ['plan_id' => $planId, ...$data], function () use ($actor, $planId, $data, $context): array {
                $this->authorizeAdmin($actor, $data['site_id']);
                $site = $this->lockReadySite($data['site_id']);
                $plan = PurchasePlan::query()->whereKey($planId)->where('site_id', $site->id)->lockForUpdate()->firstOrFail();
                if ($plan->version !== $data['version']) {
                    throw new DomainError('PURCHASE_PLAN_VERSION_CONFLICT', 'Phiếu đã có thay đổi hoặc đã được nhận từ kênh khác. Hãy đọc lại số còn chờ.', 409, ['current_version' => $plan->version]);
                }
                if (! in_array($plan->status, ['SENT', 'PARTIAL'], true)) {
                    throw new DomainError('PURCHASE_PLAN_STATE_INVALID', 'Chỉ nhận phiếu đã gửi hoặc đang nhận một phần.');
                }
                $planLines = $plan->lines()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $catalogLines = [];
                $prepared = [];
                $hasDiscrepancy = false;
                foreach ($data['lines'] as $index => $line) {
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
                        throw ValidationException::withMessages(['lines.'.$index.'.accepted_qty' => 'Tổng đã nhận vượt giới hạn lưu.']);
                    }
                    $prepared[] = [...$line, 'source' => $source, 'remaining_before_qty' => $remaining->toString(),
                        'over_received_qty' => $over->isPositive() ? $over->toString() : '0.000',
                        'new_received_qty' => $newReceived->toString(),
                        'suggested_sale_price' => $line['suggested_sale_price'] ?? $source->proposed_sale_price];
                    $catalogLines[] = ['product_id' => $source->product_id, 'supplier_id' => $plan->supplier_id];
                    $hasDiscrepancy = $hasDiscrepancy || $actual->compareTo($remaining) !== 0;
                }
                $this->catalog->assertActiveNewLots($catalogLines);

                $now = $this->clock->now();
                $terms = $this->dueDate->forReceipt($now, config('crm.supplier_cost_due_days'));
                $receiptCode = $data['code'] ?? 'NH-'.$now->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12));
                $receipt = GoodsReceipt::query()->create([
                    'code' => $receiptCode,
                    'purchase_plan_id' => $plan->id,
                    'site_id' => $site->id,
                    'shift_id' => null,
                    'business_period_id' => null,
                    'received_by' => $actor->id,
                    'received_at' => $now,
                    'posted_at' => $now,
                    'status' => 'POSTED',
                    'receipt_channel' => 'OFFICE',
                    'delivery_ref' => $data['delivery_ref'],
                    'plan_version_before' => $plan->version,
                    'version' => 1,
                    'total_qty' => $data['total_qty'],
                    'has_discrepancy' => $hasDiscrepancy,
                    'notes' => $data['notes'],
                ]);
                $location = StockLocation::query()->firstOrCreate(['site_id' => $site->id], ['type' => 'SITE']);
                $location = StockLocation::query()->whereKey($location->id)->lockForUpdate()->firstOrFail();
                $movements = [];
                $lotIds = [];
                foreach ($prepared as $index => $line) {
                    $source = $line['source'];
                    $receivedLine = GoodsReceiptLine::query()->create([
                        'goods_receipt_id' => $receipt->id,
                        'purchase_plan_id' => $plan->id,
                        'purchase_plan_line_id' => $source->id,
                        'product_id' => $source->product_id,
                        'line_no' => $index + 1,
                        'condition' => $line['condition'],
                        'accepted_qty' => $line['accepted_qty'],
                        'remaining_before_qty' => $line['remaining_before_qty'],
                        'over_received_qty' => $line['over_received_qty'],
                        'discrepancy_note' => $line['discrepancy_note'],
                    ]);
                    $lot = $this->createLotAndPrices($actor, $site, $plan->supplier_id, $receipt, $receivedLine, $line, $now, $terms);
                    $lotIds[] = $lot->id;
                    $source->fill(['received_qty' => $line['new_received_qty']])->save();
                    $movements[] = [
                        'site_id' => $site->id, 'location_id' => $location->id, 'lot_id' => $lot->id,
                        'condition' => $line['condition'], 'qty_delta' => $line['accepted_qty'],
                        'shift_id' => null, 'business_period_id' => null,
                    ];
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
                $result = [
                    'document_id' => $receipt->id, 'code' => $receipt->code, 'status' => 'POSTED',
                    'receipt_channel' => 'OFFICE', 'delivery_ref' => $receipt->delivery_ref,
                    'version' => 1, 'total_qty' => $data['total_qty'], 'plan_id' => $plan->id,
                    'plan_status' => $plan->status, 'plan_version' => $plan->version,
                    'lot_ids' => $lotIds, 'stock_event_id' => $event->id,
                    'shift_id' => null, 'business_period_id' => null,
                    'posted_at' => $now->format('Y-m-d\TH:i:s.u\Z'), 'has_discrepancy' => $hasDiscrepancy,
                ];
                $this->audit->record($context, self::RECEIVE_PLAN_OPERATION, after: $result, documentId: $receipt->id);

                return $result;
            }, fn (array $result) => $this->reads->receipt($actor, GoodsReceipt::query()->whereKey($result['document_id'])->firstOrFail()));
        } catch (QueryException $error) {
            $this->rethrowUnique($error);
        }
    }

    private function authorizeAdmin(User $actor, string $siteId): void
    {
        if ($this->staffSitePolicy->requiresSingleSiteForUser($actor)) {
            throw new AuthorizationException('Tài khoản nhân viên sạp không được dùng chức năng nhập kho trực tiếp của Admin.');
        }
        $this->access->authorize($actor, 'purchase-plans.manage', $siteId);
        $this->access->authorize($actor, 'goods-receipts.create', $siteId);
    }

    private function lockReadySite(string $siteId): Site
    {
        $site = Site::query()->whereKey($siteId)->lockForUpdate()->firstOrFail();
        if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
            throw new DomainError('STOCK_SITE_NOT_READY', 'Điểm bán chưa sẵn sàng nhập kho.');
        }
        if (Shift::query()->where('site_id', $site->id)->where('status', 'COUNTING')->lockForUpdate()->exists()) {
            throw new DomainError('SITE_COUNTING_IN_PROGRESS', 'Sạp đang có phiên kiểm kê chưa hoàn tất; không thể nhập kho trực tiếp lúc này.', 409);
        }

        return $site;
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $terms
     */
    private function createLotAndPrices(
        User $actor,
        Site $site,
        string $supplierId,
        GoodsReceipt $receipt,
        GoodsReceiptLine $receivedLine,
        array $line,
        \DateTimeImmutable $now,
        array $terms,
    ): Lot {
        $lot = Lot::query()->create([
            'lot_code' => 'LO-'.$now->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12)),
            'product_id' => $receivedLine->product_id,
            'origin_type' => 'SUPPLIER_RECEIPT',
            'opening_balance_id' => null,
            'origin_receipt_line_id' => $receivedLine->id,
            'supplier_id' => $supplierId,
            'origin_received_at' => $now,
            'fifo_at' => $now,
            'fifo_date_estimated' => false,
            'fifo_estimation_reason' => null,
            'original_qty' => $line['accepted_qty'],
            ...$terms,
            'cost_status' => 'PENDING',
            'version' => 1,
        ]);
        if ($line['unit_cost'] !== null) {
            $cost = LotCostVersion::query()->create([
                'lot_id' => $lot->id, 'unit_cost' => $line['unit_cost'], 'version' => 1,
                'recorded_by' => $actor->id, 'recorded_at' => $now,
                'reason' => 'Giá nhập xác nhận tại phiếu nhập '.$receipt->code,
            ]);
            $lot->fill(['current_cost_version_id' => $cost->id, 'cost_status' => 'KNOWN'])->save();
            $this->valuations->recordWithinTransaction($lot, $cost);
        }
        if ($line['suggested_sale_price'] !== null) {
            LotSalePriceSuggestion::query()->create([
                'lot_id' => $lot->id, 'site_id' => $site->id, 'suggested_price' => $line['suggested_sale_price'],
                'version' => 1, 'effective_at' => $now, 'changed_by' => $actor->id,
                'reason' => 'Giá bán dự kiến lúc nhập kho '.$receipt->code,
            ]);
        }

        return $lot;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validateDirect(array $input): array
    {
        $allowed = ['supplier_id', 'site_id', 'received_date', 'code', 'delivery_ref', 'notes', 'lines'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw ValidationException::withMessages(['data' => 'Dữ liệu chứa trường không được phép.']);
        }
        $values = Validator::make($input, [
            'supplier_id' => ['required', 'uuid', 'exists:suppliers,id'],
            'site_id' => ['required', 'uuid', 'exists:sites,id'],
            'received_date' => ['nullable', 'date_format:Y-m-d'],
            'code' => ['nullable', 'string', 'max:60', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D'],
            'delivery_ref' => ['nullable', 'string', 'max:120', 'regex:/\A[\x21-\x7e]{1,120}\z/D'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:200'],
        ])->validate();
        $lines = [];
        $seenProducts = [];
        $total = Quantity::of('0');
        foreach ($values['lines'] as $index => $raw) {
            $prefix = 'lines.'.$index.'.';
            if (! is_array($raw) || array_diff(array_keys($raw), ['product_id', 'accepted_qty', 'condition', 'unit_cost', 'suggested_sale_price', 'notes']) !== []) {
                throw ValidationException::withMessages(['lines.'.$index => 'Dòng nhập kho chứa trường không hợp lệ.']);
            }
            $line = Validator::make($raw, [
                'product_id' => ['required', 'uuid', 'exists:products,id'],
                'accepted_qty' => ['required', 'string'],
                'condition' => ['sometimes', Rule::in(['SELLABLE', 'HOLD'])],
                'unit_cost' => ['nullable', 'string'],
                'suggested_sale_price' => ['nullable', 'string'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ])->validate();
            if (isset($seenProducts[$line['product_id']])) {
                throw ValidationException::withMessages([$prefix.'product_id' => 'Mỗi sản phẩm chỉ khai báo một dòng trong cùng phiếu nhập trực tiếp.']);
            }
            $seenProducts[$line['product_id']] = true;
            $qty = $this->positiveQty($line['accepted_qty'], $prefix.'accepted_qty');
            $total = $total->plus($qty);
            $lines[] = [
                'product_id' => $line['product_id'],
                'accepted_qty' => $qty->toString(),
                'condition' => $line['condition'] ?? 'SELLABLE',
                'unit_cost' => $this->optionalPrice($line['unit_cost'] ?? null, $prefix.'unit_cost'),
                'suggested_sale_price' => $this->optionalPrice($line['suggested_sale_price'] ?? null, $prefix.'suggested_sale_price'),
                'notes' => isset($line['notes']) && trim($line['notes']) !== '' ? trim($line['notes']) : null,
            ];
        }

        return [
            'supplier_id' => $values['supplier_id'],
            'site_id' => $values['site_id'],
            'received_date' => $values['received_date'] ?? null,
            'code' => isset($values['code']) ? strtoupper($values['code']) : null,
            'delivery_ref' => $values['delivery_ref'] ?? null,
            'notes' => isset($values['notes']) && trim($values['notes']) !== '' ? trim($values['notes']) : null,
            'lines' => $lines,
            'total_qty' => $total->toString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validatePlanReceipt(array $input): array
    {
        $allowed = ['site_id', 'version', 'code', 'delivery_ref', 'notes', 'lines'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw ValidationException::withMessages(['data' => 'Dữ liệu chứa trường không được phép.']);
        }
        $values = Validator::make($input, [
            'site_id' => ['required', 'uuid', 'exists:sites,id'],
            'version' => ['required', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:60', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D'],
            'delivery_ref' => ['nullable', 'string', 'max:120', 'regex:/\A[\x21-\x7e]{1,120}\z/D'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:200'],
        ])->validate();
        $lines = [];
        $seen = [];
        $total = Quantity::of('0');
        foreach ($values['lines'] as $index => $raw) {
            $prefix = 'lines.'.$index.'.';
            if (! is_array($raw) || array_diff(array_keys($raw), ['purchase_plan_line_id', 'accepted_qty', 'condition', 'discrepancy_note', 'unit_cost', 'suggested_sale_price']) !== []) {
                throw ValidationException::withMessages(['lines.'.$index => 'Dòng thực nhận chứa trường không hợp lệ.']);
            }
            $line = Validator::make($raw, [
                'purchase_plan_line_id' => ['required', 'uuid'],
                'accepted_qty' => ['required', 'string'],
                'condition' => ['sometimes', Rule::in(['SELLABLE', 'HOLD'])],
                'discrepancy_note' => ['nullable', 'string', 'max:1000'],
                'unit_cost' => ['nullable', 'string'],
                'suggested_sale_price' => ['nullable', 'string'],
            ])->validate();
            if (isset($seen[$line['purchase_plan_line_id']])) {
                throw ValidationException::withMessages([$prefix.'purchase_plan_line_id' => 'Mỗi dòng kế hoạch chỉ nhận một lần trong một phiếu.']);
            }
            $seen[$line['purchase_plan_line_id']] = true;
            $qty = $this->positiveQty($line['accepted_qty'], $prefix.'accepted_qty');
            $total = $total->plus($qty);
            $note = trim((string) ($line['discrepancy_note'] ?? ''));
            $lines[] = [
                'purchase_plan_line_id' => $line['purchase_plan_line_id'],
                'accepted_qty' => $qty->toString(),
                'condition' => $line['condition'] ?? 'SELLABLE',
                'discrepancy_note' => $note === '' ? null : $note,
                'unit_cost' => $this->optionalPrice($line['unit_cost'] ?? null, $prefix.'unit_cost'),
                'suggested_sale_price' => $this->optionalPrice($line['suggested_sale_price'] ?? null, $prefix.'suggested_sale_price'),
            ];
        }

        return [
            'site_id' => $values['site_id'],
            'version' => (int) $values['version'],
            'code' => isset($values['code']) ? strtoupper($values['code']) : null,
            'delivery_ref' => $values['delivery_ref'] ?? null,
            'notes' => isset($values['notes']) && trim($values['notes']) !== '' ? trim($values['notes']) : null,
            'lines' => $lines,
            'total_qty' => $total->toString(),
        ];
    }

    private function positiveQty(string $value, string $field): Quantity
    {
        try {
            $qty = Quantity::of($value);
            if (! $qty->isPositive()) {
                throw new InvalidArgumentException;
            }

            return $qty;
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages([$field => 'Số kg thực nhận phải lớn hơn 0, tối đa 3 số lẻ.']);
        }
    }

    private function optionalPrice(?string $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            $price = UnitPrice::of($value);
            if ($price->isNegative()) {
                throw new InvalidArgumentException;
            }

            return $price->toString();
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages([$field => 'Giá phải là chuỗi decimal không âm, tối đa 4 số lẻ.']);
        }
    }

    private function rethrowUnique(QueryException $error): never
    {
        $errno = (int) ($error->errorInfo[1] ?? 0);
        if ($errno === 1062 && str_contains($error->getMessage(), 'goods_receipts_code_unique')) {
            throw ValidationException::withMessages(['code' => 'Mã phiếu nhận đã tồn tại.']);
        }
        if ($errno === 1062 && str_contains($error->getMessage(), 'goods_receipts_site_delivery_ref_unique')) {
            throw new DomainError('GOODS_RECEIPT_DELIVERY_REF_CONFLICT', 'Đợt giao hàng này đã được xác nhận nhập kho trước đó.', 409);
        }
        throw $error;
    }
}
