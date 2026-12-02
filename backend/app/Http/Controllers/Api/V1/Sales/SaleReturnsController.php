<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Sales\Queries\SaleDocumentQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SaleReturnsController extends Controller
{
    public function index(Request $request, SaleDocumentQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($request->user(), 'return', $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $filters);
    }

    public function show(Request $request, string $return, SaleDocumentQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), 'return', $return)]);
    }

    public function preview(Request $request, string $sale, PreviewSaleReturn $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($request->user(), $sale, $request->isJson() ? $request->json()->all() : $request->request->all())]);
    }

    public function store(Request $request, string $sale, ReceiveSaleReturn $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);
        $result = $action->handle($request->user(), $sale, $key, $input);

        return ApiResponse::command(new CommandContext($request->user()->id, 'sales.return.receive', $key, Sale::query()->whereKey($sale)->firstOrFail()->site_id), $result);
    }
}
