<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Actions\PreviewDebtCollection;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DebtCollectionsController extends Controller
{
    public function preview(Request $request, PreviewDebtCollection $action): JsonResponse
    {
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();

        return response()->json(['data' => $action->handle($request->user(), $input)]);
    }

    public function store(Request $request, CollectDebt $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);
        $result = $action->handle($request->user(), $key, $input);

        return ApiResponse::command(new CommandContext($request->user()->id, CollectDebt::OPERATION, $key, $result['site_id']), $result);
    }
}
