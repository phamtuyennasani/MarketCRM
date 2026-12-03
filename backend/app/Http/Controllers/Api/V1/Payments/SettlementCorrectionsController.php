<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Corrections\Actions\ApproveSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\CreateSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\PreviewCorrectionApproval;
use App\Modules\Payments\Corrections\Actions\PreviewSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\RejectSettlementCorrection;
use App\Modules\Payments\Corrections\Http\CorrectionHttpInput;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SettlementCorrectionsController extends Controller
{
    public function index(Request $request, SettlementCorrectionQuery $query): JsonResponse
    {
        return response()->json($query->listing($request->user(), $request->query()));
    }

    public function show(Request $request, string $correction, SettlementCorrectionQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $correction)]);
    }

    public function receipt(Request $request, string $receipt, SettlementCorrectionQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->receipt($request->user(), $receipt)]);
    }

    public function previewAmount(Request $request, string $receipt, PreviewSettlementCorrection $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($request->user(), CorrectionHttpInput::request($this->body($request), $receipt, 'AMOUNT'))]);
    }

    public function previewCustomer(Request $request, string $receipt, PreviewSettlementCorrection $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($request->user(), CorrectionHttpInput::request($this->body($request), $receipt, 'CUSTOMER'))]);
    }

    public function storeAmount(Request $request, string $receipt, CreateSettlementCorrection $action): JsonResponse
    {
        return $this->store($request, $receipt, 'AMOUNT', $action);
    }

    public function storeCustomer(Request $request, string $receipt, CreateSettlementCorrection $action): JsonResponse
    {
        return $this->store($request, $receipt, 'CUSTOMER', $action);
    }

    public function previewApproval(Request $request, string $correction, PreviewCorrectionApproval $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($request->user(), CorrectionHttpInput::approval($this->body($request), $correction))]);
    }

    public function approve(Request $request, string $correction, ApproveSettlementCorrection $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $body = $this->body($request);
        unset($body['request_key']);
        $result = $action->handle($request->user(), $key, CorrectionHttpInput::approval($body, $correction, true));

        return $this->command($request, ApproveSettlementCorrection::OPERATION, $key, $result);
    }

    public function reject(Request $request, string $correction, RejectSettlementCorrection $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $body = $this->body($request);
        unset($body['request_key']);
        $result = $action->handle($request->user(), $key, CorrectionHttpInput::reject($body, $correction));

        return $this->command($request, RejectSettlementCorrection::OPERATION, $key, $result);
    }

    private function store(Request $request, string $receipt, string $kind, CreateSettlementCorrection $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $body = $this->body($request);
        unset($body['request_key']);
        $result = $action->handle($request->user(), $key, CorrectionHttpInput::request($body, $receipt, $kind, true));

        return $this->command($request, CreateSettlementCorrection::OPERATION, $key, $result);
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        return $request->isJson() ? $request->json()->all() : $request->request->all();
    }

    /** @param array<string,mixed> $result */
    private function command(Request $request, string $operation, string $key, array $result): JsonResponse
    {
        return ApiResponse::command(new CommandContext($request->user()->id, $operation, $key, $result['site_id']), $result);
    }
}
