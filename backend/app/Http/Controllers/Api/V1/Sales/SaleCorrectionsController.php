<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Modules\Sales\Actions\AdjustSalePrice;
use App\Modules\Sales\Actions\PreviewSalePriceCorrection;
use App\Modules\Sales\Actions\VoidSale;
use App\Modules\Sales\Queries\SaleDocumentQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SaleCorrectionsController extends Controller
{
    public function index(Request $request, SaleDocumentQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query(), true);
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($request->user(), 'correction', $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $filters);
    }

    public function show(Request $request, string $correction, SaleDocumentQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), 'correction', $correction)]);
    }

    public function previewPrice(Request $request, string $sale, PreviewSalePriceCorrection $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($request->user(), $sale, $request->isJson() ? $request->json()->all() : $request->request->all())]);
    }

    public function price(Request $request, string $sale, AdjustSalePrice $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $sale, $key, $this->body($request));

        return $this->response($request, $sale, $key, 'sales.price-correction.post', $result);
    }

    public function void(Request $request, string $sale, VoidSale $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $sale, $key, $this->body($request));

        return $this->response($request, $sale, $key, 'sales.void', $result);
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);

        return $input;
    }

    /** @param array<string, mixed> $result */
    private function response(Request $request, string $sale, string $key, string $operation, array $result): JsonResponse
    {
        $site = Sale::query()->whereKey($sale)->firstOrFail()->site_id;

        return ApiResponse::command(new CommandContext($request->user()->id, $operation, $key, $site), $result);
    }
}
