<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Queries\InventoryFilters;
use App\Modules\Inventory\Queries\InventoryQuery;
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

    private function listing(Request $request, InventoryQuery $query, InventoryFilters $filters, string $kind): JsonResponse
    {
        $values = $filters->stock($request->query(), $kind === 'market', $kind === 'movements');
        $page = PageParameters::fromRequest($request);
        $result = $query->{$kind}($request->user(), $values, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $values, isset($values['as_of']) ? new DateTimeImmutable($values['as_of']) : null);
    }
}
