<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Transfers;

use App\Http\Controllers\Controller;
use App\Modules\Transfers\Actions\CancelTransfer;
use App\Modules\Transfers\Actions\CompleteTransferInspection;
use App\Modules\Transfers\Actions\CreateTransfer;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\PreviewDispatch;
use App\Modules\Transfers\Actions\PreviewTransferReceipt;
use App\Modules\Transfers\Actions\PreviewTransitWaste;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use App\Modules\Transfers\Actions\RecordTransitWaste;
use App\Modules\Transfers\Actions\UpdateTransfer;
use App\Modules\Transfers\Queries\TransferOperationCatalog;
use App\Modules\Transfers\Queries\TransferQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class TransfersController extends Controller
{
    public function index(Request $request, TransferQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($request->user(), $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $filters);
    }

    public function show(Request $request, string $transfer, TransferQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $transfer)]);
    }

    public function options(Request $request, TransferOperationCatalog $catalog): JsonResponse
    {
        $input = ['options' => $request->query()];
        $values = Validator::make($input, ['options' => ['required', 'array:site_id'], 'options.site_id' => ['required', 'uuid']])->validate();

        return response()->json(['data' => $catalog->source($request->user(), $values['options']['site_id'])]);
    }

    public function store(Request $request, CreateTransfer $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->command($request, $key, CreateTransfer::OPERATION, $action->handle($request->user(), $key, $this->input($request, true)));
    }

    public function update(Request $request, string $transfer, UpdateTransfer $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->command($request, $key, UpdateTransfer::OPERATION, $action->handle($request->user(), $transfer, $key, $this->input($request, true)));
    }

    public function cancel(Request $request, string $transfer, CancelTransfer $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->command($request, $key, CancelTransfer::OPERATION, $action->handle($request->user(), $transfer, $key, $this->input($request, true)));
    }

    public function previewDispatch(Request $request, string $transfer, PreviewDispatch $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($request->user(), $transfer, $this->input($request))]);
    }

    public function dispatch(Request $request, string $transfer, DispatchTransfer $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->command($request, $key, DispatchTransfer::OPERATION, $action->handle($request->user(), $transfer, $key, $this->input($request, true)));
    }

    public function previewReceipt(Request $request, string $transfer, PreviewTransferReceipt $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($request->user(), $transfer, $this->input($request))]);
    }

    public function receive(Request $request, string $transfer, ReceiveTransfer $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->command($request, $key, ReceiveTransfer::OPERATION, $action->handle($request->user(), $transfer, $key, $this->input($request, true)));
    }

    public function inspection(Request $request, string $transfer, CompleteTransferInspection $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->command($request, $key, CompleteTransferInspection::OPERATION, $action->handle($request->user(), $transfer, $key, $this->input($request, true)));
    }

    public function previewWaste(Request $request, string $transfer, PreviewTransitWaste $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($request->user(), $transfer, $this->input($request))]);
    }

    public function waste(Request $request, string $transfer, RecordTransitWaste $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);

        return $this->command($request, $key, RecordTransitWaste::OPERATION, $action->handle($request->user(), $transfer, $key, $this->input($request, true)));
    }

    /** @return array<string,mixed> */
    private function input(Request $request, bool $command = false): array
    {
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        if ($command) {
            unset($input['request_key']);
        }

        return $input;
    }

    /** @param array<string,mixed> $result */
    private function command(Request $request, string $key, string $operation, array $result): JsonResponse
    {
        return ApiResponse::command(new CommandContext($request->user()->id, $operation, $key, $result['site_id']), $result);
    }
}
