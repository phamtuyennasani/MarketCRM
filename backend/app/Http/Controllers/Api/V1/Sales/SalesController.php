<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Sales\Queries\SaleQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SalesController extends Controller
{
    public function index(Request $request, SaleQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($request->user(), $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $filters);
    }

    public function show(Request $request, string $sale, SaleQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $sale)]);
    }

    public function preview(Request $request, PreviewSale $preview): JsonResponse
    {
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();

        return response()->json(['data' => $preview->handle($request->user(), $input)]);
    }

    public function store(Request $request, PostSale $post): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $post->handle($request->user(), $key, $this->body($request));
        $sale = Sale::query()->whereKey($result['document_id'])->firstOrFail();

        return ApiResponse::command(new CommandContext($request->user()->id, 'sales.post', $key, $sale->site_id), $result);
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $data = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($data['request_key']);

        return $data;
    }
}
