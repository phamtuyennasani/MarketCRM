<?php

declare(strict_types=1);

namespace App\Http\Controllers\Office\V1;

use App\Http\Controllers\Controller;
use App\Models\BusinessPeriod;
use App\Models\Shift;
use App\Models\StockCount;
use App\Modules\Cash\Actions\ConfirmCashSource;
use App\Modules\Cash\Queries\CashQuery;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Inventory\Actions\ReturnStockCount;
use App\Modules\Inventory\Queries\CloseReportQuery;
use App\Modules\Inventory\Queries\StockCountQuery;
use App\Modules\Payments\CashClose\Actions\ApproveCashCount;
use App\Modules\Payments\CashClose\Actions\CancelCashFundMovement;
use App\Modules\Payments\CashClose\Actions\ConfirmCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovementConfirmation;
use App\Modules\Payments\CashClose\Actions\ResolveCashHandover;
use App\Modules\Payments\CashClose\Actions\ReturnCashCount;
use App\Modules\Payments\CashClose\Http\CashCloseHttpInput;
use App\Modules\Payments\CashClose\Queries\CashCloseQuery;
use App\Modules\Payments\CashClose\Queries\CashFundMovementQuery;
use App\Modules\Payments\Corrections\Actions\ApproveSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\CreateSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\PreviewCorrectionApproval;
use App\Modules\Payments\Corrections\Actions\PreviewSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\RejectSettlementCorrection;
use App\Modules\Payments\Corrections\Http\CorrectionHttpInput;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionQuery;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Payments\Cutover\Queries\CutoverQuery;
use App\Modules\Payments\Queries\PaymentReceiptQuery;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Receivables\Actions\PostReceivableAdjustment;
use App\Modules\Receivables\Queries\CustomerAccountQuery;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CancelBusinessPeriod;
use App\Modules\Shifts\Actions\CloseBusinessPeriod;
use App\Modules\Shifts\Actions\CloseShift;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\SkipPeriodSite;
use App\Modules\Shifts\PeriodPolicy;
use App\Modules\Shifts\PeriodQuery;
use App\Modules\Shifts\PeriodResource;
use App\Modules\Shifts\ShiftPolicy;
use App\Modules\Shifts\ShiftQuery;
use App\Modules\Shifts\ShiftResource;
use App\Modules\Transfers\Queries\TransferQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class OperationsController extends Controller
{
    public function __construct(private OfficeSiteScope $scope) {}

    // ─── Business Periods ────────────────────────────────────────────

    public function periods(Request $request, PeriodQuery $query, PeriodResource $resource, PeriodPolicy $policy): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $rows = $query->builder($actor, $filters)->paginate($page->perPage, ['*'], 'page', $page->page);

        return ApiResponse::paginated(
            $rows->getCollection()->map(static fn ($period): array => $resource->make($actor, $period))->all(),
            $rows->total(),
            $page,
            $filters,
            permissions: ['manage' => $policy->manages($actor)],
        );
    }

    public function period(Request $request, string $period, PeriodResource $resource): JsonResponse
    {
        return response()->json(['data' => $resource->make($this->scope->actor($request), BusinessPeriod::query()->findOrFail($period))]);
    }

    public function storePeriod(Request $request, CreateBusinessPeriod $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);

        return ApiResponse::command(new CommandContext($actor->id, 'shifts.period.create', $key), $action->handle($actor, $key, $this->scope->body($request)));
    }

    public function activatePeriod(Request $request, string $period, ActivateBusinessPeriod $action): JsonResponse
    {
        return $this->mutatePeriod($request, $period, 'activate', $action);
    }

    public function cancelPeriod(Request $request, string $period, CancelBusinessPeriod $action): JsonResponse
    {
        return $this->mutatePeriod($request, $period, 'cancel', $action);
    }

    public function closePeriod(Request $request, string $period, CloseBusinessPeriod $action): JsonResponse
    {
        return $this->mutatePeriod($request, $period, 'close', $action);
    }

    public function skipPeriodSite(Request $request, string $period, string $siteId, SkipPeriodSite $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $data = $this->scope->body($request);
        if (array_intersect(array_keys($data), ['business_period_id', 'site_id']) !== []) {
            throw ValidationException::withMessages(['data' => 'Mã kỳ và điểm lấy từ đường dẫn, không được ghi đè.']);
        }
        $result = $action->handle($actor, $key, [...$data, 'business_period_id' => $period, 'site_id' => $siteId]);

        return ApiResponse::command(new CommandContext($actor->id, 'shifts.period.skip', $key, $siteId), $result);
    }

    // ─── Shifts (read + manager close only) ──────────────────────────

    public function shifts(Request $request, ShiftQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $rows = $query->builder($actor, $filters)->paginate($page->perPage, ['*'], 'page', $page->page);

        return ApiResponse::paginated($rows->getCollection()->map(static fn ($shift): array => ShiftResource::make($shift, $actor))->all(), $rows->total(), $page, $filters);
    }

    public function shift(Request $request, string $shift, ShiftPolicy $policy): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $record = Shift::query()->with(['site', 'period', 'responsibleUser'])->findOrFail($shift);
        $policy->authorizeView($actor, $record);

        return response()->json(['data' => ShiftResource::make($record, $actor)]);
    }

    public function closeReport(Request $request, string $shift, CloseReportQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($this->scope->actor($request), $shift)]);
    }

    public function closeShift(Request $request, string $shift, CloseShift $close): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $close->handle($actor, $shift, $key, $this->scope->body($request));

        return ApiResponse::command(new CommandContext($actor->id, 'shifts.close', $key, Shift::query()->findOrFail($shift)->site_id), $result);
    }

    // ─── Stock Counts (read + office approve/return/cancel only) ─────

    public function stockCounts(Request $request, StockCountQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $query->filters($request->query(), true);
        $siteIds = $this->scope->resolveSites($actor, ['stock.view', 'inventory.count', 'inventory.adjust', 'shifts.close'], $filters['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $query->listingForSites($actor, $siteIds, $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$filters, 'site_ids' => $siteIds]);
    }

    public function stockCount(Request $request, string $count, StockCountQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($this->scope->actor($request), $count)]);
    }

    public function approveStockCount(Request $request, string $count, ApproveStockCount $action): JsonResponse
    {
        return $this->stockCountTransition($request, $count, 'approve', $action);
    }

    public function returnStockCount(Request $request, string $count, ReturnStockCount $action): JsonResponse
    {
        return $this->stockCountTransition($request, $count, 'return', $action);
    }

    public function cancelStockCount(Request $request, string $count, CancelStockCount $action): JsonResponse
    {
        return $this->stockCountTransition($request, $count, 'cancel', $action);
    }

    // ─── Receivable Cutovers ─────────────────────────────────────────

    public function cutovers(Request $request, CutoverQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $query->filters($request->query(), false);
        $siteIds = $this->scope->resolveSites($actor, ['payments.view', 'payments.cutover.manage'], $filters['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);

        return response()->json($query->listing($actor, $filters, $page, $siteIds));
    }

    public function cutover(Request $request, string $batch, CutoverQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($this->scope->actor($request), $batch)]);
    }

    public function prepareCutover(Request $request, PrepareCutover $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, $this->scope->body($request));

        return ApiResponse::command(new CommandContext($actor->id, 'payments.cutover.prepare', $key, $result['site_id']), $result);
    }

    public function freezeCutover(Request $request, string $batch, FreezeLegacy $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, $this->cutoverInput($request, $batch));

        return ApiResponse::command(new CommandContext($actor->id, 'payments.cutover.freeze', $key, $result['site_id']), $result);
    }

    public function activateCutover(Request $request, string $batch, ActivateCutover $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, $this->cutoverInput($request, $batch));

        return ApiResponse::command(new CommandContext($actor->id, 'payments.cutover.activate', $key, $result['site_id']), $result);
    }

    // ─── Customer Accounts & Receivables (no POS debt collection) ────

    public function customerAccounts(Request $request, CustomerAccountQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $query->filters($request->query(), false);
        $siteIds = $this->scope->resolveSites($actor, ['payments.view'], $filters['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($actor, $filters, $page, $siteIds);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$filters, 'site_ids' => $siteIds]);
    }

    public function customerAccount(Request $request, string $account, CustomerAccountQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($this->scope->actor($request), $account, PageParameters::fromRequest($request))]);
    }

    public function openingReceivableContext(Request $request, string $customer, CustomerAccountQuery $query): JsonResponse
    {
        $siteId = $request->validate(['site_id' => ['required', 'uuid']])['site_id'];

        return response()->json(['data' => $query->customer($this->scope->actor($request), $customer, $siteId)]);
    }

    public function postOpeningReceivable(Request $request, PostOpeningReceivable $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, $this->scope->body($request));

        return ApiResponse::command(new CommandContext($actor->id, PostOpeningReceivable::OPERATION, $key, $result['site_id']), $result);
    }

    public function postReceivableAdjustment(Request $request, PostReceivableAdjustment $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, $this->scope->body($request));

        return ApiResponse::command(new CommandContext($actor->id, PostReceivableAdjustment::OPERATION, $key, $result['site_id']), $result);
    }

    // ─── Payment Receipts & Settlement Corrections ───────────────────

    public function paymentReceipts(Request $request, PaymentReceiptQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $input = $request->query();
        $siteId = is_string($input['site_id'] ?? null) ? $input['site_id'] : null;
        $siteIds = $this->scope->resolveSites($actor, ['payments.view'], $siteId);

        return response()->json($query->listing($actor, $input, $siteIds));
    }

    public function paymentReceipt(Request $request, string $receipt, PaymentReceiptQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($this->scope->actor($request), $receipt)]);
    }

    public function receiptSettlementState(Request $request, string $receipt, SettlementCorrectionQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->receipt($this->scope->actor($request), $receipt)]);
    }

    public function settlementCorrections(Request $request, SettlementCorrectionQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $input = $request->query();
        $siteId = is_string($input['site_id'] ?? null) ? $input['site_id'] : null;
        $siteIds = $this->scope->resolveSites($actor, ['payments.view'], $siteId);

        return response()->json($query->listing($actor, $input, $siteIds));
    }

    public function settlementCorrection(Request $request, string $correction, SettlementCorrectionQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($this->scope->actor($request), $correction)]);
    }

    public function previewAmountCorrection(Request $request, string $receipt, PreviewSettlementCorrection $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($this->scope->actor($request), CorrectionHttpInput::request($this->scope->body($request, false), $receipt, 'AMOUNT'))]);
    }

    public function storeAmountCorrection(Request $request, string $receipt, CreateSettlementCorrection $action): JsonResponse
    {
        return $this->storeSettlementCorrection($request, $receipt, 'AMOUNT', $action);
    }

    public function previewCustomerCorrection(Request $request, string $receipt, PreviewSettlementCorrection $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($this->scope->actor($request), CorrectionHttpInput::request($this->scope->body($request, false), $receipt, 'CUSTOMER'))]);
    }

    public function storeCustomerCorrection(Request $request, string $receipt, CreateSettlementCorrection $action): JsonResponse
    {
        return $this->storeSettlementCorrection($request, $receipt, 'CUSTOMER', $action);
    }

    public function previewCorrectionApproval(Request $request, string $correction, PreviewCorrectionApproval $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($this->scope->actor($request), CorrectionHttpInput::approval($this->scope->body($request, false), $correction))]);
    }

    public function approveCorrection(Request $request, string $correction, ApproveSettlementCorrection $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, CorrectionHttpInput::approval($this->scope->body($request), $correction, true));

        return ApiResponse::command(new CommandContext($actor->id, ApproveSettlementCorrection::OPERATION, $key, $result['site_id']), $result);
    }

    public function rejectCorrection(Request $request, string $correction, RejectSettlementCorrection $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, CorrectionHttpInput::reject($this->scope->body($request), $correction));

        return ApiResponse::command(new CommandContext($actor->id, RejectSettlementCorrection::OPERATION, $key, $result['site_id']), $result);
    }

    // ─── Cash Reads & Office Approvals (no POS open/fund/count-save) ─

    public function cashSources(Request $request, CashQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $input = $request->query();
        $siteId = is_string($input['site_id'] ?? null) ? $input['site_id'] : null;
        $siteIds = $this->scope->resolveSites($actor, ['cash.view'], $siteId);

        return response()->json($query->sources($actor, $input, $siteIds));
    }

    public function cashSource(Request $request, string $source, CashQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->source($this->scope->actor($request), $source)]);
    }

    public function confirmCashSource(Request $request, ConfirmCashSource $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, $this->scope->body($request));

        return ApiResponse::command(new CommandContext($actor->id, ConfirmCashSource::OPERATION, $key, $result['site_id']), $result);
    }

    public function cashSessions(Request $request, CashQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $input = $request->query();
        $siteId = is_string($input['site_id'] ?? null) ? $input['site_id'] : null;
        $siteIds = $this->scope->resolveSites($actor, ['cash.view'], $siteId);

        return response()->json($query->sessions($actor, $input, $siteIds));
    }

    public function cashSession(Request $request, string $session, CashQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->session($this->scope->actor($request), $session)]);
    }

    public function cashCounts(Request $request, CashCloseQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $input = $request->query();
        $siteId = is_string($input['site_id'] ?? null) ? $input['site_id'] : null;
        $siteIds = $this->scope->resolveSites($actor, ['cash.view', 'cash.count', 'cash.count.approve'], $siteId);
        unset($input['site_id']);

        return response()->json($query->counts($actor, $input, $siteIds));
    }

    public function cashCount(Request $request, string $count, CashCloseQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->count($this->scope->actor($request), $count)]);
    }

    public function shiftCashCount(Request $request, string $shift, CashCloseQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->shift($this->scope->actor($request), $shift)]);
    }

    public function approveCashCount(Request $request, string $count, ApproveCashCount $action): JsonResponse
    {
        return $this->cashCountTransition($request, $count, 'approve', $action);
    }

    public function returnCashCount(Request $request, string $count, ReturnCashCount $action): JsonResponse
    {
        return $this->cashCountTransition($request, $count, 'return', $action);
    }

    public function cashHandovers(Request $request, CashCloseQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $input = $request->query();
        $siteId = is_string($input['site_id'] ?? null) ? $input['site_id'] : null;
        $siteIds = $this->scope->resolveSites($actor, ['cash.view', 'cash.handover', 'cash.handover.resolve', 'cash.count.approve'], $siteId);
        unset($input['site_id']);

        return response()->json($query->handovers($actor, $input, $siteIds));
    }

    public function cashHandover(Request $request, string $handover, CashCloseQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->handover($this->scope->actor($request), $handover, $request->query())]);
    }

    public function cashHandoverLine(Request $request, string $line, CashCloseQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->line($this->scope->actor($request), $line)]);
    }

    public function resolveCashHandoverLine(Request $request, string $line, ResolveCashHandover $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, CashCloseHttpInput::line($this->scope->body($request), $line, 'resolve'));

        return ApiResponse::command(new CommandContext($actor->id, 'cash.handovers.resolve', $key, $result['site_id']), $result);
    }

    public function cashFundMovements(Request $request, CashFundMovementQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $input = $request->query();
        $siteId = is_string($input['site_id'] ?? null) ? $input['site_id'] : null;
        $siteIds = $this->scope->resolveSites($actor, ['cash.view', 'cash.remit', 'cash.count.approve', 'cash.handover.resolve'], $siteId);
        unset($input['site_id']);

        return response()->json($query->index($actor, $input, $siteIds));
    }

    public function cashFundMovement(Request $request, string $movement, CashFundMovementQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($this->scope->actor($request), $movement)]);
    }

    public function previewFundMovementConfirmation(Request $request, string $movement, PreviewCashFundMovementConfirmation $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($this->scope->actor($request), CashCloseHttpInput::confirmMovement($this->scope->body($request, false), $movement))]);
    }

    public function confirmFundMovement(Request $request, string $movement, ConfirmCashFundMovement $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, CashCloseHttpInput::confirmMovement($this->scope->body($request), $movement, true));

        return ApiResponse::command(new CommandContext($actor->id, 'cash.fund-movements.confirm', $key, $result['site_id']), $result);
    }

    public function cancelFundMovement(Request $request, string $movement, CancelCashFundMovement $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, CashCloseHttpInput::cancelMovement($this->scope->body($request), $movement));

        return ApiResponse::command(new CommandContext($actor->id, 'cash.fund-movements.cancel', $key, $result['site_id']), $result);
    }

    // ─── Historical Transfers (100% read-only) ───────────────────────

    public function transfers(Request $request, TransferQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $query->filters($request->query(), false, true);
        $siteIds = $this->scope->resolveSites($actor, ['transfers.view'], $filters['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($actor, $filters, $page, $siteIds);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$filters, 'site_ids' => $siteIds]);
    }

    public function transfer(Request $request, string $transfer, TransferQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($this->scope->actor($request), $transfer)]);
    }

    public function transferDiscrepancies(Request $request, TransferQuery $query): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $query->filters($request->query(), true, true);
        $siteIds = $this->scope->resolveSites($actor, ['transfers.view'], $filters['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $query->discrepancies($actor, $filters, $page, $siteIds);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$filters, 'site_ids' => $siteIds]);
    }

    public function transferDiscrepancy(Request $request, string $discrepancy, TransferQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->discrepancy($this->scope->actor($request), $discrepancy)]);
    }

    // ─── Internal helpers ────────────────────────────────────────────

    private function mutatePeriod(Request $request, string $period, string $operation, ActivateBusinessPeriod|CancelBusinessPeriod|CloseBusinessPeriod $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $data = $this->scope->body($request);
        if (array_key_exists('business_period_id', $data)) {
            throw ValidationException::withMessages(['data' => 'Mã kỳ lấy từ đường dẫn, không được ghi đè.']);
        }
        $result = $action->handle($actor, $key, [...$data, 'business_period_id' => $period]);

        return ApiResponse::command(new CommandContext($actor->id, 'shifts.period.'.$operation, $key), $result);
    }

    private function stockCountTransition(Request $request, string $count, string $operation, ApproveStockCount|ReturnStockCount|CancelStockCount $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $count, $key, $this->scope->body($request));
        $site = StockCount::query()->whereKey($result['document_id'])->firstOrFail()->site_id;

        return ApiResponse::command(new CommandContext($actor->id, 'inventory.stock-count.'.$operation, $key, $site), $result);
    }

    private function cashCountTransition(Request $request, string $count, string $verb, ApproveCashCount|ReturnCashCount $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, CashCloseHttpInput::count($this->scope->body($request), $count, $verb));

        return ApiResponse::command(new CommandContext($actor->id, 'cash.counts.'.$verb, $key, $result['site_id']), $result);
    }

    /** @return array<string, mixed> */
    private function cutoverInput(Request $request, string $batch): array
    {
        $input = $this->scope->body($request);
        if (array_key_exists('cutover_batch_id', $input)) {
            throw ValidationException::withMessages(['cutover_batch_id' => 'Đợt chuyển sổ được xác định từ đường dẫn.']);
        }
        $input['cutover_batch_id'] = $batch;

        return $input;
    }

    private function storeSettlementCorrection(Request $request, string $receipt, string $kind, CreateSettlementCorrection $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, CorrectionHttpInput::request($this->scope->body($request), $receipt, $kind, true));

        return ApiResponse::command(new CommandContext($actor->id, CreateSettlementCorrection::OPERATION, $key, $result['site_id']), $result);
    }
}
