<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Transfers;

use App\Http\Controllers\Controller;
use App\Modules\Transfers\Actions\CancelTransferCompensation;
use App\Modules\Transfers\Actions\ConfirmTransferCompensation;
use App\Modules\Transfers\Actions\CreateTransferCompensation;
use App\Modules\Transfers\Actions\PreviewTransferCompensation;
use App\Modules\Transfers\Actions\ResolveTransferDifference;
use App\Modules\Transfers\Queries\TransferCompensationQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class TransferCompensationsController extends Controller
{
    public function options(Request $request, string $transfer, TransferCompensationQuery $query): JsonResponse
    {
        $input = Validator::make(['options' => $request->query()], ['options' => ['required', 'array:site_id'], 'options.site_id' => ['required', 'uuid']])->validate();

        return response()->json(['data' => $query->options($request->user(), $transfer, $input['options']['site_id'])]);
    }

    public function show(Request $request, string $transfer, string $compensation, TransferCompensationQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $transfer, $compensation)]);
    }

    public function posting(Request $request, string $transfer, string $compensation, string $posting, TransferCompensationQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->posting($request->user(), $transfer, $compensation, $posting)]);
    }

    public function store(Request $request, string $transfer, CreateTransferCompensation $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->result($request, $key, CreateTransferCompensation::OPERATION, $action->handle($request->user(), $transfer, $key, $this->input($request)));
    }

    public function confirm(Request $request, string $transfer, string $compensation, ConfirmTransferCompensation $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->result($request, $key, ConfirmTransferCompensation::OPERATION, $action->handle($request->user(), $transfer, $compensation, $key, $this->input($request)));
    }

    public function preview(Request $request, string $transfer, string $compensation, PreviewTransferCompensation $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($request->user(), $transfer, $compensation, $this->input($request, false))]);
    }

    public function resolve(Request $request, string $transfer, string $compensation, ResolveTransferDifference $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->result($request, $key, ResolveTransferDifference::OPERATION, $action->handle($request->user(), $transfer, $compensation, $key, $this->input($request)));
    }

    public function cancel(Request $request, string $transfer, string $compensation, CancelTransferCompensation $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->result($request, $key, CancelTransferCompensation::OPERATION, $action->handle($request->user(), $transfer, $compensation, $key, $this->input($request)));
    }

    /** @return array<string, mixed> */
    private function input(Request $request, bool $command = true): array
    {
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        if ($command) {
            unset($input['request_key']);
        }

        return $input;
    }

    /** @param array<string, mixed> $result */
    private function result(Request $request, string $key, string $operation, array $result): JsonResponse
    {
        return ApiResponse::command(new CommandContext($request->user()->id, $operation, $key, $result['site_id']), $result);
    }
}
