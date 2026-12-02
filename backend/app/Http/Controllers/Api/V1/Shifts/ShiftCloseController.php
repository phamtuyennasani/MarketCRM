<?php

namespace App\Http\Controllers\Api\V1\Shifts;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use App\Modules\Inventory\Queries\CloseReportQuery;
use App\Modules\Shifts\Actions\CloseShift;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShiftCloseController extends Controller
{
    public function store(Request $request, string $shift, CloseShift $close): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);
        $result = $close->handle($request->user(), $shift, $key, $input);

        return ApiResponse::command(new CommandContext($request->user()->id, 'shifts.close', $key, Shift::query()->findOrFail($shift)->site_id), $result);
    }

    public function show(Request $request, string $shift, CloseReportQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $shift)]);
    }
}
