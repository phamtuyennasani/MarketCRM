<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Http\Controllers\Controller;
use App\Models\StockCount;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Inventory\Actions\ReturnStockCount;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Inventory\Queries\StockCountQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class StockCountsController extends Controller
{
    public function index(Request $request, StockCountQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($request->user(), $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $filters);
    }

    public function show(Request $request, string $count, StockCountQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $count)]);
    }

    public function begin(Request $request, string $shift, BeginStockCount $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $input = $this->body($request);
        if (($input['expected_shift_id'] ?? null) !== $shift) {
            throw ValidationException::withMessages(['expected_shift_id' => 'Ca kiểm kê phải khớp ca đang xem.']);
        }
        $result = $action->handle($request->user(), $key, $input);

        return $this->response($request, $key, 'begin', $result);
    }

    public function update(Request $request, string $count, SaveStockCount $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->response($request, $key, 'save', $action->handle($request->user(), $count, $key, $this->body($request)));
    }

    public function submit(Request $request, string $count, SubmitStockCount $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->response($request, $key, 'submit', $action->handle($request->user(), $count, $key, $this->body($request)));
    }

    public function approve(Request $request, string $count, ApproveStockCount $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->response($request, $key, 'approve', $action->handle($request->user(), $count, $key, $this->body($request)));
    }

    public function returnToDraft(Request $request, string $count, ReturnStockCount $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->response($request, $key, 'return', $action->handle($request->user(), $count, $key, $this->body($request)));
    }

    public function cancel(Request $request, string $count, CancelStockCount $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->response($request, $key, 'cancel', $action->handle($request->user(), $count, $key, $this->body($request)));
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);

        return $input;
    }

    /** @param array<string, mixed> $result */
    private function response(Request $request, string $key, string $operation, array $result): JsonResponse
    {
        $site = StockCount::query()->whereKey($result['document_id'])->firstOrFail()->site_id;

        return ApiResponse::command(new CommandContext($request->user()->id, 'inventory.stock-count.'.$operation, $key, $site), $result);
    }
}
