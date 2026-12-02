<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Transfers;

use App\Http\Controllers\Controller;
use App\Modules\Transfers\Queries\TransferQuery;
use App\Support\Http\ApiResponse;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TransferDiscrepanciesController extends Controller
{
    public function index(Request $request, TransferQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query(), true);
        $page = PageParameters::fromRequest($request);
        $result = $query->discrepancies($request->user(), $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $filters);
    }

    public function show(Request $request, string $discrepancy, TransferQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->discrepancy($request->user(), $discrepancy)]);
    }
}
