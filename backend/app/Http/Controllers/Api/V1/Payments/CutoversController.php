<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Payments\Cutover\Queries\CutoverQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class CutoversController extends Controller
{
    public function index(Request $request, CutoverQuery $query): JsonResponse
    {
        return response()->json($query->listing($request->user(), $query->filters($request->query()), PageParameters::fromRequest($request)));
    }

    public function show(Request $request, string $batch, CutoverQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $batch)]);
    }

    public function prepare(Request $request, PrepareCutover $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, $this->input($request));

        return ApiResponse::command(new CommandContext($request->user()->id, 'payments.cutover.prepare', $key, $result['site_id']), $result);
    }

    public function freeze(Request $request, string $batch, FreezeLegacy $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, $this->input($request, $batch));

        return ApiResponse::command(new CommandContext($request->user()->id, 'payments.cutover.freeze', $key, $result['site_id']), $result);
    }

    public function activate(Request $request, string $batch, ActivateCutover $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, $this->input($request, $batch));

        return ApiResponse::command(new CommandContext($request->user()->id, 'payments.cutover.activate', $key, $result['site_id']), $result);
    }

    /** @return array<string,mixed> */
    private function input(Request $request, ?string $batch = null): array
    {
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);
        if ($batch !== null) {
            if (array_key_exists('cutover_batch_id', $input)) {
                throw ValidationException::withMessages(['cutover_batch_id' => 'Đợt chuyển sổ được xác định từ đường dẫn.']);
            }
            $input['cutover_batch_id'] = $batch;
        }

        return $input;
    }
}
