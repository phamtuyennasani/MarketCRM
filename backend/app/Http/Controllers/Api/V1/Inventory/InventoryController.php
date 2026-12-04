<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Queries\AdminStockAdjustmentQuery;
use App\Modules\Inventory\Queries\InventoryFilters;
use App\Modules\Inventory\Queries\InventoryQuery;
use App\Modules\Inventory\Queries\LotSalePriceQuery;
use App\Support\Http\ApiResponse;
use App\Support\Http\PageParameters;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InventoryController extends Controller
{
    public function balances(Request $request, InventoryQuery $query, InventoryFilters $filters): JsonResponse
    {
        return $this->listing($request, $query, $filters, 'balances');
    }

    public function availability(Request $request, InventoryQuery $query, InventoryFilters $filters): JsonResponse
    {
        return $this->listing($request, $query, $filters, 'availability');
    }

    public function movements(Request $request, InventoryQuery $query, InventoryFilters $filters): JsonResponse
    {
        return $this->listing($request, $query, $filters, 'movements');
    }

    public function market(Request $request, InventoryQuery $query, InventoryFilters $filters): JsonResponse
    {
        return $this->listing($request, $query, $filters, 'market');
    }

    public function lot(Request $request, string $lot, InventoryQuery $query): JsonResponse
    {
        $siteId = $request->validate(['site_id' => ['required', 'uuid']])['site_id'];

        return response()->json(['data' => $query->lot($request->user(), $lot, $siteId)]);
    }

    public function lotSalePrices(Request $request, string $lot, LotSalePriceQuery $query): JsonResponse
    {
        $siteId = $request->validate(['site_id' => ['required', 'uuid']])['site_id'];

        return response()->json(['data' => $query->history($request->user(), $lot, $siteId)]);
    }

    public function stockAdjustments(Request $request, AdminStockAdjustmentQuery $query): JsonResponse
    {
        $siteId = $request->validate(['site_id' => ['required', 'uuid']])['site_id'];
        $page = PageParameters::fromRequest($request);
        $result = $query->index($request->user(), [$siteId], $request->query(), $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $result['filters']);
    }

    public function stockAdjustment(Request $request, string $adjustment, AdminStockAdjustmentQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $adjustment)]);
    }

    private function listing(Request $request, InventoryQuery $query, InventoryFilters $filters, string $kind): JsonResponse
    {
        $values = $filters->stock($request->query(), $kind === 'market', $kind === 'movements');
        $page = PageParameters::fromRequest($request);
        $result = $query->{$kind}($request->user(), $values, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $values, isset($values['as_of']) ? new DateTimeImmutable($values['as_of']) : null);
    }
}
