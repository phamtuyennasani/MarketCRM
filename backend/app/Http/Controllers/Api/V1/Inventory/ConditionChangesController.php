<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Http\Controllers\Controller;
use App\Models\StockConditionChange;
use App\Modules\Inventory\Actions\ChangeStockCondition;
use App\Modules\Inventory\Queries\StockDocumentQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ConditionChangesController extends Controller
{
    public function index(Request $request, StockDocumentQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($request->user(), 'condition', $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $filters);
    }

    public function show(Request $request, string $document, StockDocumentQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), 'condition', $document)]);
    }

    public function store(Request $request, ChangeStockCondition $post): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);
        $result = $post->handle($request->user(), $key, $input);
        $site = StockConditionChange::query()->whereKey($result['document_id'])->firstOrFail()->site_id;

        return ApiResponse::command(new CommandContext($request->user()->id, 'inventory.condition-change.post', $key, $site), $result);
    }
}
