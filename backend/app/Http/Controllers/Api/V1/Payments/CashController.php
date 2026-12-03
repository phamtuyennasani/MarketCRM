<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Cash\Actions\ConfirmCashSource;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Cash\Queries\CashQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CashController extends Controller
{
    public function sources(Request $request, CashQuery $query): JsonResponse
    {
        return response()->json($query->sources($request->user(), $request->query()));
    }

    public function source(Request $request, string $source, CashQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->source($request->user(), $source)]);
    }

    public function sessions(Request $request, CashQuery $query): JsonResponse
    {
        return response()->json($query->sessions($request->user(), $request->query()));
    }

    public function session(Request $request, string $session, CashQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->session($request->user(), $session)]);
    }

    public function confirmSource(Request $request, ConfirmCashSource $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, $this->body($request));

        return ApiResponse::command(new CommandContext($request->user()->id, ConfirmCashSource::OPERATION, $key, $result['site_id']), $result);
    }

    public function fund(Request $request, FundCashSession $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, $this->body($request));

        return ApiResponse::command(new CommandContext($request->user()->id, FundCashSession::OPERATION, $key, $result['site_id']), $result);
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);

        return $input;
    }
}
