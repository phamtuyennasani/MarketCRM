<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Receivables\Actions\PostReceivableAdjustment;
use App\Modules\Receivables\Queries\CustomerAccountQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CustomerAccountsController extends Controller
{
    public function index(Request $request, CustomerAccountQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($request->user(), $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $filters);
    }

    public function show(Request $request, string $account, CustomerAccountQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $account, PageParameters::fromRequest($request))]);
    }

    public function openingContext(Request $request, string $customer, CustomerAccountQuery $query): JsonResponse
    {
        $data = $request->validate(['site_id' => ['required', 'uuid']]);

        return response()->json(['data' => $query->customer($request->user(), $customer, $data['site_id'])]);
    }

    public function postOpening(Request $request, PostOpeningReceivable $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $input = $this->body($request);
        $result = $action->handle($request->user(), $key, $input);

        return ApiResponse::command(new CommandContext($request->user()->id, PostOpeningReceivable::OPERATION, $key, $result['site_id']), $result);
    }

    public function adjust(Request $request, PostReceivableAdjustment $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, $this->body($request));

        return ApiResponse::command(new CommandContext($request->user()->id, PostReceivableAdjustment::OPERATION, $key, $result['site_id']), $result);
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);

        return $input;
    }
}
