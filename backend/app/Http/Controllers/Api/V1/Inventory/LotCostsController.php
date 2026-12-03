<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Queries\LotCostQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

final class LotCostsController extends Controller
{
    public function index(Request $request, LotCostQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $rows = $query->listing($request->user(), $filters, $page);

        return ApiResponse::paginated($rows['data'], $rows['total'], $page, $filters);
    }

    public function show(Request $request, string $lot, LotCostQuery $query): JsonResponse
    {
        $site = $request->validate(['site_id' => ['required', 'uuid']])['site_id'];

        return response()->json(['data' => $query->show($request->user(), $lot, $site)]);
    }

    public function store(Request $request, string $lot, PostLotCostVersion $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);
        $result = $action->handle($request->user(), $lot, $key, $input);

        return ApiResponse::command(new CommandContext($request->user()->id, PostLotCostVersion::OPERATION, $key, $result['site_id']), $result);
    }

    public function bulk(Request $request, PostLotCostVersion $action): JsonResponse
    {
        foreach (array_keys($request->isJson() ? $request->json()->all() : $request->request->all()) as $field) {
            if (! in_array($field, ['site_id', 'rows'], true)) {
                throw ValidationException::withMessages([$field => 'Trường nhập giá nhiều lô không được hỗ trợ.']);
            }
        }
        $input = $request->validate([
            'site_id' => ['required', 'uuid'], 'rows' => ['required', 'array', 'min:1', 'max:50'],
            'rows.*' => ['required', 'array:lot_id,version,unit_cost,reason,request_key'],
            'rows.*.lot_id' => ['required', 'uuid', 'distinct'],
            'rows.*.request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D', 'distinct'],
        ]);
        $results = [];
        foreach ($input['rows'] as $index => $row) {
            $lot = $row['lot_id'];
            $key = $row['request_key'];
            unset($row['lot_id'], $row['request_key']);
            try {
                $result = $action->handle($request->user(), $lot, $key, ['site_id' => $input['site_id'], ...$row]);
                $results[] = ['index' => $index, 'lot_id' => $lot, 'request_key' => $key, 'status' => 200, 'result' => $result];
            } catch (Throwable $exception) {
                $response = ApiResponse::exception($exception, $request);
                if ($response->status() >= 500) {
                    report($exception);
                }
                $results[] = ['index' => $index, 'lot_id' => $lot, 'request_key' => $key, 'status' => $response->status(), 'error' => $response->getData(true)];
            }
        }

        return response()->json(['data' => $results]);
    }
}
