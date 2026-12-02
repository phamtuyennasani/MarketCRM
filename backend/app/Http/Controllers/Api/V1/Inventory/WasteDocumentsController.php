<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Http\Controllers\Controller;
use App\Models\WasteDocument;
use App\Modules\Inventory\Actions\PostWaste;
use App\Modules\Inventory\Queries\StockDocumentQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WasteDocumentsController extends Controller
{
    public function index(Request $request, StockDocumentQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($request->user(), 'waste', $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $filters);
    }

    public function show(Request $request, string $document, StockDocumentQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), 'waste', $document)]);
    }

    public function store(Request $request, PostWaste $post): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);
        $result = $post->handle($request->user(), $key, $input);
        $site = WasteDocument::query()->whereKey($result['document_id'])->firstOrFail()->site_id;

        return ApiResponse::command(new CommandContext($request->user()->id, 'inventory.waste.post', $key, $site), $result);
    }
}
