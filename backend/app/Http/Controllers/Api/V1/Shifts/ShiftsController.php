<?php

namespace App\Http\Controllers\Api\V1\Shifts;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Shifts\ShiftOpeningQuery;
use App\Modules\Shifts\ShiftPolicy;
use App\Modules\Shifts\ShiftQuery;
use App\Modules\Shifts\ShiftResource;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShiftsController extends Controller
{
    public function index(Request $request, ShiftQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $rows = $query->builder($request->user(), $filters)->paginate($page->perPage, ['*'], 'page', $page->page);

        return ApiResponse::paginated($rows->getCollection()->map(fn ($shift) => ShiftResource::make($shift, $request->user()))->all(), $rows->total(), $page, $filters);
    }

    public function show(Request $request, string $shift, ShiftPolicy $policy): JsonResponse
    {
        $record = Shift::query()->with(['site', 'period', 'responsibleUser'])->findOrFail($shift);
        $policy->authorizeView($request->user(), $record);

        return response()->json(['data' => ShiftResource::make($record, $request->user())]);
    }

    public function current(Request $request, ShiftPolicy $policy): JsonResponse
    {
        $siteId = $request->validate(['site_id' => ['required', 'uuid']])['site_id'];
        $policy->authorizeSiteView($request->user(), $siteId);
        $shift = Shift::query()->with(['site', 'period', 'responsibleUser'])->where('site_id', $siteId)->whereIn('status', ['OPEN', 'COUNTING'])->first();

        return response()->json(['data' => $shift ? ShiftResource::make($shift, $request->user()) : null]);
    }

    public function openingContext(Request $request, ShiftOpeningQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->read($request->user(), $request->query())])->header('Cache-Control', 'private, no-store');
    }

    public function open(Request $request, OpenShift $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $data = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($data['request_key']);
        $result = $action->handle($request->user(), $key, $data);

        return ApiResponse::command(new CommandContext($request->user()->id, 'shifts.open', $key, $result['site_id']), $result);
    }
}
