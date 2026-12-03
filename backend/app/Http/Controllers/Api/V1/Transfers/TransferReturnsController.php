<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Transfers;

use App\Http\Controllers\Controller;
use App\Modules\Transfers\Actions\CloseTransferReturnRemainder;
use App\Modules\Transfers\Actions\ConfirmTransferReturnRemainder;
use App\Modules\Transfers\Actions\CreateTransferReturn;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
use App\Modules\Transfers\Queries\TransferReturnQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TransferReturnsController extends Controller
{
    public function show(Request $request, string $transfer, string $resolution, TransferReturnQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $transfer, $resolution)]);
    }

    public function store(Request $request, string $transfer, CreateTransferReturn $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->result($request, $key, CreateTransferReturn::OPERATION,
            $action->handle($request->user(), $transfer, $key, $this->input($request)));
    }

    public function receive(Request $request, string $transfer, string $resolution, ReceiveTransferReturn $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->result($request, $key, ReceiveTransferReturn::OPERATION,
            $action->handle($request->user(), $transfer, $resolution, $key, $this->input($request)));
    }

    public function confirm(Request $request, string $transfer, string $resolution, ConfirmTransferReturnRemainder $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->result($request, $key, ConfirmTransferReturnRemainder::OPERATION,
            $action->handle($request->user(), $transfer, $resolution, $key, $this->input($request)));
    }

    public function close(Request $request, string $transfer, string $resolution, CloseTransferReturnRemainder $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->result($request, $key, CloseTransferReturnRemainder::OPERATION,
            $action->handle($request->user(), $transfer, $resolution, $key, $this->input($request)));
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);

        return $input;
    }

    /** @param array<string, mixed> $result */
    private function result(Request $request, string $key, string $operation, array $result): JsonResponse
    {
        return ApiResponse::command(new CommandContext($request->user()->id, $operation, $key, $result['site_id']), $result);
    }
}
