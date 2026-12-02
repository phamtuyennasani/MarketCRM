<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\Queries\GoodsReceiptQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GoodsReceiptsController extends Controller
{
    public function index(Request $request, GoodsReceiptQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($request->user(), $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $filters);
    }

    public function show(Request $request, string $receipt, GoodsReceiptQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $receipt)]);
    }

    public function store(Request $request, string $plan, ReceiveGoods $receive): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $data = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($data['request_key']);
        $result = $receive->handle($request->user(), $plan, $key, $data);
        $receipt = GoodsReceipt::query()->whereKey($result['document_id'])->firstOrFail();

        return ApiResponse::command(new CommandContext($request->user()->id, 'purchasing.goods-receipt.receive', $key, $receipt->site_id), $result);
    }
}
