<?php

declare(strict_types=1);

namespace App\Support\Commands;

use App\Models\Attachment;
use App\Models\GoodsReceipt;
use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\LotSalePriceSuggestion;
use App\Models\PurchasePlan;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockConditionChange;
use App\Models\StockCount;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferInspection;
use App\Models\TransferReceipt;
use App\Models\TransferResolution;
use App\Models\TransferReturnClosure;
use App\Models\TransferReturnConfirmation;
use App\Models\TransferReturnReceipt;
use App\Models\TransferTransitWaste;
use App\Models\User;
use App\Models\WasteDocument;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Actions\PostLotSalePriceSuggestion;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Modules\Inventory\Services\LotCostAccess;
use App\Modules\Inventory\StockCountAccess;
use App\Modules\Payments\CheckoutResultLookup;
use App\Modules\Payments\Contracts\CheckoutContextProvider;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Modules\Payments\Cutover\Services\CutoverResultLookup;
use App\Modules\Payments\FinancialResultLookup;
use App\Modules\Payments\ShiftOpeningResultLookup;
use App\Modules\Purchasing\Actions\StoreReceiptImage;
use App\Modules\Purchasing\PurchasingAccess;
use App\Modules\Purchasing\ReceiptAttachmentPolicy;
use App\Modules\Reporting\Financial\Data\FinancialReportKinds;
use App\Modules\Reporting\Financial\Services\FinancialReportExportService;
use App\Modules\Reporting\Services\ReportExportService;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Attachments\SaleReturnAttachments;
use App\Modules\Sales\Attachments\StoreSaleReturnImage;
use App\Modules\Sales\Queries\SaleReturnFinancialStatus;
use App\Modules\Sales\SalesAccess;
use App\Modules\Shifts\ShiftPolicy;
use App\Modules\Transfers\TransfersAccess;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class RequestResultLookup
{
    private const array PLAN_OPERATIONS = [
        'purchasing.purchase-plan.save', 'purchasing.purchase-plan.send', 'purchasing.purchase-plan.cancel',
        'purchasing.purchase-plan.close-short', 'purchasing.purchase-plan.copy',
    ];

    private const array COUNT_OPERATIONS = [
        'inventory.condition-change.post', 'inventory.waste.post', 'inventory.stock-count.begin', 'inventory.stock-count.save',
        'inventory.stock-count.submit', 'inventory.stock-count.approve', 'inventory.stock-count.return', 'inventory.stock-count.cancel', 'shifts.close',
    ];

    private const array INVENTORY_IMAGE_OPERATIONS = [
        'inventory.waste-image.store' => InventoryAttachments::WASTE_IMAGE,
        'inventory.stock-count-image.store' => InventoryAttachments::STOCK_COUNT_IMAGE,
        'inventory.stock-condition-image.store' => InventoryAttachments::STOCK_CONDITION_IMAGE,
    ];

    private const array SALE_CORRECTION_OPERATIONS = ['sales.void', 'sales.return.receive', 'sales.price-correction.post'];

    private const array TRANSFER_OPERATIONS = ['transfers.create', 'transfers.update', 'transfers.cancel', 'transfers.dispatch',
        'transfers.receipt.post', 'transfers.inspection.complete', 'transfers.transit-waste.post',
        'transfers.return.create', 'transfers.return.receive', 'transfers.return.confirm-remainder', 'transfers.return.close-remainder',
        'transfers.compensation.create', 'transfers.compensation.confirm', 'transfers.compensation.resolve', 'transfers.compensation.cancel'];

    public function __construct(private PurchasingAccess $reads, private ReceiptAttachmentPolicy $images, private Access $access,
        private SalesAccess $sales, private StockCountAccess $counts, private InventoryAttachments $inventoryImages, private SaleReturnAttachments $returnImages,
        private TransfersAccess $transfers) {}

    /**
     * Return only the original command's public result, after current source authorization.
     * Missing results remain indeterminate: clients must retain the original key for retry.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function handle(User $actor, array $filters): array
    {
        return $this->lookup($actor, $filters, false);
    }

    /** Office recovery for management writers; mobile admission is unchanged.
     * @param  array<string,mixed>  $filters
     * @return array<string,mixed>
     */
    public function handleOffice(User $actor, array $filters): array
    {
        if (($filters['operation'] ?? null) === OfficeStockAdjustmentResultLookup::OPERATION) {
            return app(OfficeStockAdjustmentResultLookup::class)->read($actor, $filters);
        }
        if (($filters['operation'] ?? null) === OfficeDirectReceiptResultLookup::OPERATION) {
            return app(OfficeDirectReceiptResultLookup::class)->read($actor, $filters);
        }
        if (($filters['operation'] ?? null) === OfficePeriodCreateResultLookup::OPERATION) {
            return app(OfficePeriodCreateResultLookup::class)->read($actor, $filters);
        }
        if (in_array($filters['operation'] ?? null, OfficePurchasePlanResultLookup::OPERATIONS, true)) {
            return app(OfficePurchasePlanResultLookup::class)->read($actor, $filters);
        }

        $result = $this->lookup($actor, $filters, true);
        if (in_array($result['operation'] ?? null, OfficeCashReviewResultAccess::OPERATIONS, true)) {
            app(OfficeCashReviewResultAccess::class)->assertCurrent($actor, $result);
        }

        return $result;
    }

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function lookup(User $actor, array $filters, bool $office): array
    {
        foreach (array_keys($filters) as $field) {
            if (! in_array($field, ['operation', 'request_key', 'site_id'], true)) {
                throw ValidationException::withMessages([$field => 'Trường tra cứu không được hỗ trợ.']);
            }
        }
        $values = Validator::make($filters, [
            'operation' => ['required', 'string', Rule::in([...self::PLAN_OPERATIONS, ...self::COUNT_OPERATIONS, ...array_keys(self::INVENTORY_IMAGE_OPERATIONS),
                ...self::SALE_CORRECTION_OPERATIONS, ...self::TRANSFER_OPERATIONS,
                'purchasing.goods-receipt.receive', StoreReceiptImage::OPERATION, PostSale::OPERATION, StoreSaleReturnImage::OPERATION, PostLotCostVersion::OPERATION, 'reports.export.create', 'shifts.open',
                ...FinancialResultLookup::OPERATIONS, ...CutoverResultLookup::OPERATIONS, FinancialReportExportService::OPERATION,
                ...($office ? [PostLotSalePriceSuggestion::OPERATION] : [])])],
            'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
            'site_id' => ['required', 'uuid'],
        ])->validate();
        if (! User::query()->whereKey($actor->id)->where('is_active', true)->exists()) {
            throw new AuthorizationException('Tài khoản không hoạt động.');
        }
        $request = RequestResult::query()->where('actor_user_id', $actor->id)->where('operation', $values['operation'])
            ->where('request_key', $values['request_key'])->where('site_id', $values['site_id'])->first();
        if ($request === null) {
            throw $this->missing();
        }
        if ($request->getAttribute('posted_at') === null || $request->getAttribute('result_payload') === null) {
            if ($values['operation'] === 'shifts.open') {
                app(ShiftPolicy::class)->authorizeSiteView($actor, $values['site_id']);
            } elseif (in_array($values['operation'], CutoverResultLookup::OPERATIONS, true)) {
                app(CutoverResultLookup::class)->authorize($actor, $values['operation'], $values['site_id']);
            } elseif (in_array($values['operation'], FinancialResultLookup::OPERATIONS, true)) {
                app(FinancialResultLookup::class)->authorize($actor, $values['operation'], $values['site_id']);
            } elseif ($values['operation'] === 'financial-reports.export.create') {
                $this->authorizePendingFinancialExport($actor, $values['site_id']);
            } elseif (in_array($values['operation'], self::PLAN_OPERATIONS, true)) {
                $this->reads->planSite($actor, $values['site_id']);
            } elseif ($values['operation'] === 'purchasing.goods-receipt.receive') {
                $this->access->authorize($actor, 'goods-receipts.view', $values['site_id']);
            } elseif ($values['operation'] === PostSale::OPERATION || in_array($values['operation'], self::SALE_CORRECTION_OPERATIONS, true)) {
                $this->sales->site($actor, $values['site_id']);
            } elseif ($values['operation'] === StoreSaleReturnImage::OPERATION) {
                if (! $this->returnImages->create($actor, $values['site_id'])) {
                    throw new AuthorizationException('Bạn không còn quyền tải ảnh trả hàng tại điểm này.');
                }
            } elseif ($values['operation'] === 'reports.export.create') {
                $this->access->authorize($actor, 'reports.view', $values['site_id']);
            } elseif ($values['operation'] === PostLotCostVersion::OPERATION) {
                if (! $this->access->allows($actor, 'costs.manage', $values['site_id']) && ! $this->access->allows($actor, 'costs.view', $values['site_id'])) {
                    throw new AuthorizationException('Bạn không còn quyền giá nhập tại điểm này.');
                }
            } elseif ($values['operation'] === PostLotSalePriceSuggestion::OPERATION) {
                $this->authorizeSalePriceResult($actor, $values['site_id']);
            } elseif (in_array($values['operation'], self::TRANSFER_OPERATIONS, true)) {
                $this->transfers->viewSite($actor, $values['site_id']);
            } elseif (in_array($values['operation'], self::COUNT_OPERATIONS, true)) {
                $this->counts->site($actor, $values['site_id']);
            } elseif (isset(self::INVENTORY_IMAGE_OPERATIONS[$values['operation']])) {
                if (! $this->inventoryImages->create($actor, $values['site_id'], self::INVENTORY_IMAGE_OPERATIONS[$values['operation']])) {
                    throw new AuthorizationException('Bạn không còn quyền tải ảnh kho tại điểm này.');
                }
            } elseif (! $this->images->create($actor, $values['site_id'])) {
                throw new AuthorizationException('Bạn không còn quyền tải ảnh thực nhận tại điểm này.');
            }
            throw new RequestInProgress($values['operation'], $values['request_key']);
        }
        $reference = $request->getAttribute('result_reference');
        $result = $request->getAttribute('result_payload');
        if (! is_string($reference) || ! Str::isUuid($reference) || ! is_array($result) || ($result['document_id'] ?? null) !== $reference) {
            throw $this->missing();
        }

        if ($values['operation'] === 'shifts.open') {
            $shift = Shift::query()->whereKey($reference)->where('site_id', $values['site_id'])->where('opened_by', $actor->id)->first();
            if ($shift === null) {
                throw $this->missing();
            }
            app(ShiftPolicy::class)->authorizeView($actor, $shift);
            if ($shift->operating_mode === 'STOCK_AND_CASH') {
                $safe = app(ShiftOpeningResultLookup::class)->read($actor, $shift, $request, $result);
            } else {
                $safe = ['document_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'site_id' => $shift->site_id,
                    'status' => 'OPEN', 'operating_mode' => 'STOCK_ONLY', 'version' => 1];
                if (app(CanonicalPayload::class)->hash($safe) !== app(CanonicalPayload::class)->hash($result)) {
                    throw $this->missing();
                }
            }
        } elseif (in_array($values['operation'], CutoverResultLookup::OPERATIONS, true)) {
            $safe = app(CutoverResultLookup::class)->read($actor, $values['operation'], $values['site_id'], $request->id, $result);
        } elseif (in_array($values['operation'], FinancialResultLookup::OPERATIONS, true)) {
            $safe = app(FinancialResultLookup::class)->read($actor, $values['operation'], $values['site_id'], $request->id, $result);
        } elseif (in_array($values['operation'], self::PLAN_OPERATIONS, true)) {
            $plan = PurchasePlan::query()->whereKey($reference)->where('site_id', $values['site_id'])->first();
            if ($plan === null) {
                throw $this->missing();
            }
            $this->reads->plan($actor, $plan);
            $safe = array_intersect_key($result, array_flip(['document_id', 'status', 'version', 'source_document_id']));
        } elseif ($values['operation'] === 'purchasing.goods-receipt.receive') {
            $receipt = GoodsReceipt::query()->whereKey($reference)->where('site_id', $values['site_id'])->first();
            if ($receipt === null) {
                throw $this->missing();
            }
            $this->reads->receipt($actor, $receipt);
            $safe = array_intersect_key($result, array_flip(['document_id', 'status', 'version', 'total_qty', 'plan_id', 'plan_status',
                'plan_version', 'stock_event_id', 'shift_id', 'business_period_id', 'posted_at', 'has_discrepancy']));
        } elseif ($values['operation'] === PostSale::OPERATION) {
            $sale = Sale::query()->whereKey($reference)->where('site_id', $values['site_id'])->first();
            if ($sale === null) {
                throw $this->missing();
            }
            app(CheckoutContextProvider::class)->result($actor, $sale);
            $safe = $sale->shift->operating_mode === 'STOCK_AND_CASH'
                ? app(CheckoutResultLookup::class)->read($actor, $sale, $request, $result)
                : array_intersect_key($result, array_flip(['document_id', 'status', 'version', 'total_qty', 'total_amount', 'stock_event_id',
                    'shift_id', 'business_period_id', 'posted_at']));
        } elseif (in_array($values['operation'], self::SALE_CORRECTION_OPERATIONS, true)) {
            $document = $values['operation'] === 'sales.return.receive'
                ? SaleReturn::query()->whereKey($reference)->where('site_id', $values['site_id'])->where('status', 'POSTED')->first()
                : SaleCorrection::query()->whereKey($reference)->where('site_id', $values['site_id'])->where('status', 'POSTED')
                    ->where('type', $values['operation'] === 'sales.void' ? 'VOID' : 'PRICE')->first();
            if ($document === null) {
                throw $this->missing();
            }
            $this->sales->site($actor, $document->site_id);
            app(SaleReturnFinancialBridge::class)->authorizeResult($actor, $result,
                new CommandContext($actor->id, $values['operation'], $values['request_key'], $values['site_id']));
            $safe = array_intersect_key($result, array_flip(['document_id', 'type', 'status', 'version', 'sale_id', 'site_id', 'shift_id',
                'business_period_id', 'posted_at', 'affected_qty', 'total_revenue_delta', 'base_void_amount', 'effective_void_amount', 'linked_void_delta',
                'total_qty', 'total_original_amount', 'total_effective_amount', 'price_reversal_delta', 'financial_status', 'stock_event_id', 'waste_document_id', 'waste_event_id', 'financial_resolution_id']));
            if ($values['operation'] === 'sales.return.receive') {
                if (isset($result['settlement'])) {
                    $safe['settlement'] = array_intersect_key($result['settlement'], array_flip([
                        'settlement_policy', 'status', 'return_value', 'debt_before', 'debt_cancel_amount', 'refund_amount',
                        'debt_after', 'debt_entry_id', 'refund_obligation_id', 'beneficiary_kind', 'recipient_reference',
                    ]));
                    if (! $this->access->allows($actor, 'customers.view', $document->site_id)) {
                        unset($safe['settlement']['recipient_reference']);
                    }
                }
                $status = app(SaleReturnFinancialStatus::class)->current($actor, $document->id, $document->site_id);
                if ($status !== null) {
                    $safe['effective_financial_status'] = $status;
                }
            }
        } elseif ($values['operation'] === 'financial-reports.export.create') {
            $safe = app(FinancialReportExportService::class)->result($actor, $request, $result);
            if (($safe['site_id'] ?? null) !== $values['site_id']) {
                throw $this->missing();
            }
        } elseif ($values['operation'] === 'reports.export.create') {
            $safe = app(ReportExportService::class)->metadata($actor, $reference);
            if (($safe['site_id'] ?? null) !== $values['site_id']) {
                throw $this->missing();
            }
        } elseif ($values['operation'] === PostLotCostVersion::OPERATION) {
            $cost = LotCostVersion::query()->find($reference);
            $lot = $cost ? Lot::query()->find($cost->lot_id) : null;
            if ($lot === null || ($result['site_id'] ?? null) !== $values['site_id'] || ($result['lot_id'] ?? null) !== $lot->id) {
                throw $this->missing();
            }
            app(LotCostAccess::class)->result($actor, $lot, $values['site_id']);
            $safe = array_intersect_key($result, array_flip(['document_id', 'type', 'lot_id', 'site_id', 'version', 'cost_version_id', 'cost_version', 'unit_cost', 'recorded_at', 'valuation_request_id', 'valuation_status']));
        } elseif ($values['operation'] === PostLotSalePriceSuggestion::OPERATION) {
            $this->authorizeSalePriceResult($actor, $values['site_id']);
            $price = LotSalePriceSuggestion::query()->whereKey($reference)->where('site_id', $values['site_id'])
                ->where('changed_by', $actor->id)->first();
            if ($price === null || ! Lot::query()->whereKey($price->lot_id)->exists()
                || ! $this->salePriceLotAtSite($price->lot_id, $values['site_id'])) {
                throw $this->missing();
            }
            $safe = ['document_id' => $price->id, 'type' => 'LOT_SALE_PRICE_SUGGESTION', 'lot_id' => $price->lot_id,
                'site_id' => $price->site_id, 'version' => $price->version, 'suggested_price' => $price->suggested_price,
                'reason' => $price->reason, 'changed_by' => $price->changed_by,
                'effective_at' => $price->effective_at->utc()->format('Y-m-d\TH:i:s.u\Z')];
            if (app(CanonicalPayload::class)->hash($safe) !== app(CanonicalPayload::class)->hash($result)) {
                throw $this->missing();
            }
            $this->authorizeSalePriceResult($actor, $values['site_id']);
        } elseif (in_array($values['operation'], self::TRANSFER_OPERATIONS, true)) {
            $safe = $this->transferResult($actor, $values['operation'], $values['site_id'], $reference, $result);
        } elseif ($values['operation'] === StoreSaleReturnImage::OPERATION) {
            $attachment = Attachment::query()->whereKey($reference)->where('site_id', $values['site_id'])->first();
            if ($attachment === null || ($result['attachment_id'] ?? null) !== $reference) {
                throw $this->missing();
            }
            if (! $this->returnImages->view($actor, $attachment)) {
                throw new AuthorizationException('Bạn không còn quyền xem ảnh trả hàng này.');
            }
            $safe = ['document_id' => $reference, 'attachment_id' => $reference, 'mime_type' => $attachment->mime_type, 'size' => $attachment->size,
                'url' => route('sales.sale-return-images.show', $attachment)];
        } elseif (in_array($values['operation'], self::COUNT_OPERATIONS, true)) {
            $model = match ($values['operation']) {
                'inventory.condition-change.post' => StockConditionChange::class,
                'inventory.waste.post' => WasteDocument::class,
                'shifts.close' => ShiftCloseSnapshot::class,
                default => StockCount::class,
            };
            $document = $model::query()->whereKey($reference)->where('site_id', $values['site_id'])->first();
            if ($document === null) {
                throw $this->missing();
            }
            $this->counts->site($actor, $document->site_id);
            $safe = array_intersect_key($result, array_flip(['document_id', 'status', 'version', 'site_id', 'shift_id', 'business_period_id',
                'shift_version', 'stock_count_id', 'count_version', 'closed_at', 'cutoff_at', 'stock_event_id', 'total_qty', 'posted_at', 'from_condition', 'to_condition']));
        } elseif (isset(self::INVENTORY_IMAGE_OPERATIONS[$values['operation']])) {
            $purpose = self::INVENTORY_IMAGE_OPERATIONS[$values['operation']];
            $attachment = Attachment::query()->whereKey($reference)->where('site_id', $values['site_id'])->first();
            if ($attachment === null || ($result['attachment_id'] ?? null) !== $reference) {
                throw $this->missing();
            }
            if (! $this->inventoryImages->view($actor, $attachment, $purpose)) {
                throw new AuthorizationException('Bạn không còn quyền xem ảnh kho này.');
            }
            $safe = ['document_id' => $reference, 'attachment_id' => $reference, 'mime_type' => $attachment->mime_type, 'size' => $attachment->size,
                'url' => route('inventory.'.InventoryAttachments::type($purpose)['segment'].'.show', $attachment)];
        } else {
            $attachment = Attachment::query()->whereKey($reference)->where('site_id', $values['site_id'])->first();
            if ($attachment === null || ($result['attachment_id'] ?? null) !== $reference) {
                throw $this->missing();
            }
            if (! $this->images->view($actor, $attachment)) {
                throw new AuthorizationException('Bạn không còn quyền xem ảnh thực nhận này.');
            }
            $safe = ['document_id' => $reference, 'attachment_id' => $reference,
                'mime_type' => $attachment->getAttribute('mime_type'), 'size' => $attachment->getAttribute('size'),
                'url' => route('purchasing.receipt-images.show', ['attachment' => $reference])];
        }

        return [...$safe, 'operation' => $values['operation'], 'request_key' => $values['request_key'], 'site_id' => $values['site_id']];
    }

    /** Match PostLotSalePriceSuggestion replay admission, including a writer whose read grant was not added. */
    private function authorizeSalePriceResult(User $actor, string $siteId): void
    {
        if (! User::query()->whereKey($actor->id)->where('is_active', true)->exists()) {
            throw new AuthorizationException('Tài khoản không hoạt động.');
        }
        foreach (['costs.view', 'costs.manage', 'purchase-plans.view', 'purchase-plans.manage', 'stock.view'] as $permission) {
            if ($this->access->allows($actor, $permission, $siteId)) {
                return;
            }
        }
        throw new AuthorizationException('Bạn không có quyền xem giá bán dự kiến tại sạp này.');
    }

    private function salePriceLotAtSite(string $lotId, string $siteId): bool
    {
        return DB::table('stock_movements')->where('location_type', 'SITE')->where('site_id', $siteId)->where('lot_id', $lotId)->exists()
            || DB::table('stock_balances as b')->join('stock_locations as l', 'l.id', '=', 'b.location_id')
                ->where('l.type', 'SITE')->where('l.site_id', $siteId)->where('b.lot_id', $lotId)->exists();
    }

    private function authorizePendingFinancialExport(User $actor, string $siteId): void
    {
        $this->access->authorize($actor, 'reports.view', $siteId);
        // No artifact or payload is available while the claim is pending. Only
        // the owner may learn that their key remains indeterminate, and they
        // must still be admitted to a financial family at the original site.
        foreach (array_keys(FinancialReportKinds::LABELS) as $kind) {
            if (collect(FinancialReportKinds::requirements($kind))->every(fn (string $permission): bool => $this->access->allows($actor, $permission, $siteId))) {
                return;
            }
        }

        throw new AuthorizationException('Bạn không còn quyền xem báo cáo tài chính tại điểm của yêu cầu này.');
    }

    private function missing(): DomainError
    {
        return new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa có kết quả xác định. Giữ nguyên mã yêu cầu để tra lại hoặc gửi lại cùng lệnh.', 404);
    }

    /** @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private function transferResult(User $actor, string $operation, string $siteId, string $id, array $result): array
    {
        if (str_starts_with($operation, 'transfers.compensation.')) {
            return $this->transferCompensationResult($actor, $operation, $siteId, $id, $result);
        }
        if (str_starts_with($operation, 'transfers.return.')) {
            return $this->transferReturnResult($actor, $operation, $siteId, $id, $result);
        }
        if (in_array($operation, ['transfers.create', 'transfers.update', 'transfers.cancel', 'transfers.dispatch'], true)) {
            $transfer = Transfer::query()->whereKey($id)->where('source_site_id', $siteId)->first();
            $type = 'TRANSFER';
        } else {
            $model = match ($operation) {
                'transfers.receipt.post' => TransferReceipt::class,
                'transfers.inspection.complete' => TransferInspection::class,
                'transfers.transit-waste.post' => TransferTransitWaste::class,
                default => throw $this->missing(),
            };
            $column = $operation === 'transfers.transit-waste.post' ? 'responsibility_site_id' : 'site_id';
            $document = $model::query()->whereKey($id)->where($column, $siteId)->where('status', 'POSTED')->first();
            if ($document === null) {
                throw $this->missing();
            }
            $transfer = Transfer::query()->whereKey($document->transfer_id)->first();
            $type = match ($operation) {
                'transfers.receipt.post' => 'TRANSFER_RECEIPT', 'transfers.inspection.complete' => 'TRANSFER_INSPECTION',
                'transfers.transit-waste.post' => 'TRANSFER_TRANSIT_WASTE',
            };
        }
        if ($transfer === null || ($result['transfer_id'] ?? null) !== $transfer->id || ($result['type'] ?? null) !== $type) {
            throw $this->missing();
        }
        $this->transfers->view($actor, $transfer);

        return array_intersect_key($result, array_flip(['document_id', 'transfer_id', 'type', 'site_id', 'source_site_id', 'destination_site_id',
            'status', 'version', 'transfer_version', 'transfer_status', 'shift_id', 'business_period_id', 'posted_at', 'stock_event_id',
            'total_qty', 'qty', 'total_declared_qty', 'total_accepted_qty', 'total_excess_qty', 'receipt_ref', 'inspection_id',
            'discrepancy_ids', 'discrepancy_id', 'transit_location_id', 'dispatched_version']));
    }

    /** @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private function transferReturnResult(User $actor, string $operation, string $siteId, string $id, array $result): array
    {
        [$model, $type] = match ($operation) {
            'transfers.return.create' => [TransferResolution::class, 'TRANSFER_RESOLUTION'],
            'transfers.return.receive' => [TransferReturnReceipt::class, 'TRANSFER_RETURN_RECEIPT'],
            'transfers.return.confirm-remainder' => [TransferReturnConfirmation::class, 'TRANSFER_RETURN_CONFIRMATION'],
            'transfers.return.close-remainder' => [TransferReturnClosure::class, 'TRANSFER_RETURN_CLOSURE'],
            default => throw $this->missing(),
        };
        $document = $model::query()->whereKey($id)->where('site_id', $siteId)->first();
        if ($document === null || ($result['type'] ?? null) !== $type
            || ($operation === 'transfers.return.receive' && $document->getAttribute('status') !== 'POSTED')) {
            throw $this->missing();
        }
        $resolution = $document instanceof TransferResolution ? $document
            : TransferResolution::query()->whereKey($document->getAttribute('resolution_id'))->first();
        if ($resolution === null || ($result['resolution_id'] ?? null) !== $resolution->id || ($result['transfer_id'] ?? null) !== $resolution->transfer_id) {
            throw $this->missing();
        }
        $this->transfers->view($actor, Transfer::query()->findOrFail($resolution->transfer_id));

        return array_intersect_key($result, array_flip(['document_id', 'type', 'transfer_id', 'resolution_id', 'site_id', 'code',
            'status', 'version', 'resolution_version', 'qty', 'received_qty', 'reserved_qty', 'released_qty', 'receipt_ref', 'condition',
            'shift_id', 'business_period_id', 'posted_at', 'confirmation_id', 'stock_event_id']));
    }

    /** @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private function transferCompensationResult(User $actor, string $operation, string $siteId, string $id, array $result): array
    {
        $confirmation = $operation === 'transfers.compensation.confirm'
            ? TransferCompensationConfirmation::query()->whereKey($id)->where('site_id', $siteId)->first() : null;
        $case = $operation === 'transfers.compensation.confirm'
            ? ($confirmation === null ? null : TransferCompensation::query()->whereKey($confirmation->compensation_id)->first())
            : TransferCompensation::query()->whereKey($id)->first();
        $type = $operation === 'transfers.compensation.confirm' ? 'TRANSFER_COMPENSATION_CONFIRMATION' : 'TRANSFER_COMPENSATION';
        if ($case === null || ($result['type'] ?? null) !== $type || ($result['compensation_id'] ?? null) !== $case->id
            || ($result['transfer_id'] ?? null) !== $case->transfer_id || ! in_array($siteId, [$case->source_site_id, $case->destination_site_id], true)
            || ($operation === 'transfers.compensation.create' && $case->site_id !== $siteId)) {
            throw $this->missing();
        }
        $this->transfers->view($actor, Transfer::query()->findOrFail($case->transfer_id));

        return array_intersect_key($result, array_flip(['document_id', 'type', 'compensation_id', 'transfer_id', 'site_id', 'version',
            'transfer_version', 'status', 'wait_reasons', 'posting_ids', 'stock_event_ids', 'confirmation_id', 'posted_at']));
    }
}
