<?php

declare(strict_types=1);

namespace App\Http\Controllers\Office\V1;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Payments\Refunds\Actions\RegisterReturnResolution;
use App\Modules\Payments\Refunds\Http\RefundHttpInput;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use App\Modules\Sales\Actions\AdjustSalePrice;
use App\Modules\Sales\Actions\PreviewSalePriceCorrection;
use App\Modules\Sales\Actions\VoidSale;
use App\Modules\Sales\Queries\SaleDocumentQuery;
use App\Modules\Sales\Queries\SaleQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SalesReturnsController extends Controller
{
    public function __construct(
        private OfficeSiteScope $scope,
        private SaleQuery $sales,
        private SaleDocumentQuery $documents,
        private RefundQuery $refunds,
    ) {}

    public function sales(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $this->sales->filters($request->query(), true);
        $siteIds = $this->scope->resolveSites($actor, ['sales.view'], $filters['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $this->sales->listing($actor, $filters, $page, $siteIds);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$filters, 'site_ids' => $siteIds]);
    }

    public function sale(Request $request, string $sale): JsonResponse
    {
        return response()->json(['data' => $this->sales->show($this->scope->actor($request), $sale)]);
    }

    public function returns(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $this->documents->filters($request->query(), false, true);
        $siteIds = $this->scope->resolveSites($actor, ['sales.view'], $filters['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $this->documents->listing($actor, 'return', $filters, $page, $siteIds);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$filters, 'site_ids' => $siteIds]);
    }

    public function showReturn(Request $request, string $return): JsonResponse
    {
        return response()->json(['data' => $this->documents->show($this->scope->actor($request), 'return', $return)]);
    }

    public function corrections(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $this->documents->filters($request->query(), true, true);
        $siteIds = $this->scope->resolveSites($actor, ['sales.view'], $filters['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $this->documents->listing($actor, 'correction', $filters, $page, $siteIds);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$filters, 'site_ids' => $siteIds]);
    }

    public function showCorrection(Request $request, string $correction): JsonResponse
    {
        return response()->json(['data' => $this->documents->show($this->scope->actor($request), 'correction', $correction)]);
    }

    public function voidSale(Request $request, string $sale, VoidSale $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $sale, $key, $this->scope->body($request));
        $siteId = Sale::query()->whereKey($sale)->firstOrFail()->site_id;

        return ApiResponse::command(new CommandContext($actor->id, 'sales.void', $key, $siteId), $result);
    }

    public function previewPriceCorrection(Request $request, string $sale, PreviewSalePriceCorrection $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($this->scope->actor($request), $sale, $this->scope->body($request, false))]);
    }

    public function storePriceCorrection(Request $request, string $sale, AdjustSalePrice $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $sale, $key, $this->scope->body($request));
        $siteId = Sale::query()->whereKey($sale)->firstOrFail()->site_id;

        return ApiResponse::command(new CommandContext($actor->id, 'sales.price-correction.post', $key, $siteId), $result);
    }

    public function resolutions(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $query = $request->query();
        $siteId = is_string($query['site_id'] ?? null) ? $query['site_id'] : null;
        $siteIds = $this->scope->resolveSites($actor, ['payments.view'], $siteId);

        return response()->json($this->refunds->resolutions($actor, $query, $siteIds));
    }

    public function resolution(Request $request, string $resolution): JsonResponse
    {
        return response()->json(['data' => $this->refunds->resolution($this->scope->actor($request), $resolution)]);
    }

    public function returnRegistrationContext(Request $request, string $return): JsonResponse
    {
        return response()->json(['data' => $this->refunds->registration($this->scope->actor($request), 'RETURN', $return)]);
    }

    public function registerReturn(Request $request, string $return, RegisterReturnResolution $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, RefundHttpInput::registration($this->scope->body($request), 'RETURN', $return));

        return ApiResponse::command(new CommandContext($actor->id, RegisterReturnResolution::OPERATION, $key, $result['site_id']), $result);
    }

    public function voidRegistrationContext(Request $request, string $correction): JsonResponse
    {
        return response()->json(['data' => $this->refunds->registration($this->scope->actor($request), 'VOID', $correction)]);
    }

    public function registerVoid(Request $request, string $correction, RegisterReturnResolution $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, RefundHttpInput::registration($this->scope->body($request), 'VOID', $correction));

        return ApiResponse::command(new CommandContext($actor->id, RegisterReturnResolution::OPERATION, $key, $result['site_id']), $result);
    }

    public function previewResolutionApproval(Request $request, string $resolution, PreviewReturnResolution $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($this->scope->actor($request), RefundHttpInput::approval($this->scope->body($request, false), $resolution))]);
    }

    public function approveResolution(Request $request, string $resolution, ApproveReturnResolution $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, RefundHttpInput::approval($this->scope->body($request), $resolution, true));

        return ApiResponse::command(new CommandContext($actor->id, ApproveReturnResolution::OPERATION, $key, $result['site_id']), $result);
    }

    public function obligations(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $query = $request->query();
        $siteId = is_string($query['site_id'] ?? null) ? $query['site_id'] : null;
        $siteIds = $this->scope->resolveSites($actor, ['payments.view'], $siteId);

        return response()->json($this->refunds->obligations($actor, $query, $siteIds));
    }

    public function obligation(Request $request, string $obligation): JsonResponse
    {
        return response()->json(['data' => $this->refunds->obligation($this->scope->actor($request), $obligation, $request->query())]);
    }

    public function payoutIntent(Request $request, string $obligation, string $intent): JsonResponse
    {
        return response()->json(['data' => $this->refunds->intent($this->scope->actor($request), $obligation, $intent)]);
    }
}
