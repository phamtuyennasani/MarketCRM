<?php

namespace App\Http\Controllers\Api\V1\Shifts;

use App\Http\Controllers\Controller;
use App\Models\BusinessPeriod;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CancelBusinessPeriod;
use App\Modules\Shifts\Actions\CloseBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\SkipPeriodSite;
use App\Modules\Shifts\PeriodPolicy;
use App\Modules\Shifts\PeriodQuery;
use App\Modules\Shifts\PeriodResource;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class BusinessPeriodsController extends Controller
{
    public function index(Request $request, PeriodQuery $query, PeriodResource $resource, PeriodPolicy $policy): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $rows = $query->builder($request->user(), $filters)->paginate($page->perPage, ['*'], 'page', $page->page);

        return ApiResponse::paginated($rows->getCollection()->map(fn ($period) => $resource->make($request->user(), $period))->all(), $rows->total(), $page, $filters, permissions: ['manage' => $policy->manages($request->user())]);
    }

    public function show(Request $request, string $period, PeriodResource $resource): JsonResponse
    {
        return response()->json(['data' => $resource->make($request->user(), BusinessPeriod::query()->findOrFail($period))]);
    }

    public function store(Request $request, CreateBusinessPeriod $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $data = $this->body($request);

        return ApiResponse::command(new CommandContext($request->user()->id, 'shifts.period.create', $key), $action->handle($request->user(), $key, $data));
    }

    public function activate(Request $request, string $period, ActivateBusinessPeriod $action): JsonResponse
    {
        return $this->mutation($request, $period, 'activate', $action);
    }

    public function cancel(Request $request, string $period, CancelBusinessPeriod $action): JsonResponse
    {
        return $this->mutation($request, $period, 'cancel', $action);
    }

    public function close(Request $request, string $period, CloseBusinessPeriod $action): JsonResponse
    {
        return $this->mutation($request, $period, 'close', $action);
    }

    public function skip(Request $request, string $period, string $siteId, SkipPeriodSite $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $data = $this->body($request);
        $this->rejectRouteOverrides($data, ['business_period_id', 'site_id']);
        $result = $action->handle($request->user(), $key, [...$data, 'business_period_id' => $period, 'site_id' => $siteId]);

        return ApiResponse::command(new CommandContext($request->user()->id, 'shifts.period.skip', $key, $siteId), $result);
    }

    private function mutation(Request $request, string $period, string $operation, ActivateBusinessPeriod|CancelBusinessPeriod|CloseBusinessPeriod $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $data = $this->body($request);
        $this->rejectRouteOverrides($data, ['business_period_id']);
        $result = $action->handle($request->user(), $key, [...$data, 'business_period_id' => $period]);

        return ApiResponse::command(new CommandContext($request->user()->id, 'shifts.period.'.$operation, $key), $result);
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $data = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($data['request_key']);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     */
    private function rejectRouteOverrides(array $data, array $keys): void
    {
        if (array_intersect(array_keys($data), $keys) !== []) {
            throw ValidationException::withMessages(['data' => 'Mã kỳ và điểm lấy từ đường dẫn, không được ghi đè.']);
        }
    }
}
