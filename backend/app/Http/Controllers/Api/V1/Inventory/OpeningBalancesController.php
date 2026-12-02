<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Http\Controllers\Controller;
use App\Models\OpeningBalance;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Queries\InventoryFilters;
use App\Modules\Inventory\Queries\OpeningQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class OpeningBalancesController extends Controller
{
    public function index(Request $request, OpeningQuery $query, InventoryFilters $filters): JsonResponse
    {
        $values = $filters->openings($request->query());
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($request->user(), $values, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $values);
    }

    public function show(Request $request, string $opening, OpeningQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $opening)]);
    }

    public function store(Request $request, SaveOpeningBalance $save): JsonResponse
    {
        return $this->save($request, $save);
    }

    public function update(Request $request, string $opening, SaveOpeningBalance $save): JsonResponse
    {
        return $this->save($request, $save, $opening);
    }

    public function post(Request $request, string $opening, PostOpeningBalance $post): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $data = $this->body($request);
        if (array_key_exists('opening_balance_id', $data)) {
            throw ValidationException::withMessages(['opening_balance_id' => 'Mã chứng từ lấy từ đường dẫn.']);
        }
        $result = $post->handle($request->user(), $key, [...$data, 'opening_balance_id' => $opening]);

        return ApiResponse::command(new CommandContext($request->user()->id, 'inventory.opening.post', $key, OpeningBalance::query()->whereKey($result['document_id'])->firstOrFail()->site_id), $result);
    }

    private function save(Request $request, SaveOpeningBalance $save, ?string $id = null): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $data = $this->body($request);
        $result = $save->handle($request->user(), $key, $data, $id);

        return ApiResponse::command(new CommandContext($request->user()->id, 'inventory.opening.save', $key, $data['site_id']), $result);
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $data = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($data['request_key']);

        return $data;
    }
}
