<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\CancelPayoutIntent;
use App\Modules\Payments\Refunds\Actions\CreatePayoutIntent;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Actions\PreviewRefundPayoutIntent;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Payments\Refunds\Actions\RegisterReturnResolution;
use App\Modules\Payments\Refunds\Http\RefundHttpInput;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Strict route identities and immutable command responses for proven refund workflows. */
final class RefundsController extends Controller
{
    public function resolutions(Request $request, RefundQuery $query): JsonResponse
    {
        return response()->json($query->resolutions($request->user(), $request->query()));
    }

    public function resolution(Request $request, string $resolution, RefundQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->resolution($request->user(), $resolution)]);
    }

    public function returnContext(Request $request, string $return, RefundQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->registration($request->user(), 'RETURN', $return)]);
    }

    public function voidContext(Request $request, string $correction, RefundQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->registration($request->user(), 'VOID', $correction)]);
    }

    public function registerReturn(Request $request, string $return, RegisterReturnResolution $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, RefundHttpInput::registration($this->body($request, true), 'RETURN', $return));

        return $this->command($request, RegisterReturnResolution::OPERATION, $key, $result);
    }

    public function registerVoid(Request $request, string $correction, RegisterReturnResolution $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, RefundHttpInput::registration($this->body($request, true), 'VOID', $correction));

        return $this->command($request, RegisterReturnResolution::OPERATION, $key, $result);
    }

    public function previewApproval(Request $request, string $resolution, PreviewReturnResolution $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($request->user(), RefundHttpInput::approval($this->body($request), $resolution))]);
    }

    public function approve(Request $request, string $resolution, ApproveReturnResolution $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, RefundHttpInput::approval($this->body($request, true), $resolution, true));

        return $this->command($request, ApproveReturnResolution::OPERATION, $key, $result);
    }

    public function obligations(Request $request, RefundQuery $query): JsonResponse
    {
        return response()->json($query->obligations($request->user(), $request->query()));
    }

    public function obligation(Request $request, string $obligation, RefundQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->obligation($request->user(), $obligation, $request->query())]);
    }

    public function previewIntent(Request $request, string $obligation, PreviewRefundPayoutIntent $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($request->user(), RefundHttpInput::intent($this->body($request), $obligation))]);
    }

    public function createIntent(Request $request, string $obligation, CreatePayoutIntent $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, RefundHttpInput::intent($this->body($request, true), $obligation, true));

        return $this->command($request, CreatePayoutIntent::OPERATION, $key, $result);
    }

    public function intent(Request $request, string $obligation, string $intent, RefundQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->intent($request->user(), $obligation, $intent)]);
    }

    public function confirm(Request $request, string $obligation, string $intent, PostRefundPayout $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, RefundHttpInput::confirmation($this->body($request, true), $obligation, $intent));

        return $this->command($request, PostRefundPayout::OPERATION, $key, $result);
    }

    public function cancel(Request $request, string $obligation, string $intent, CancelPayoutIntent $action, RefundQuery $query): JsonResponse
    {
        // Verify both path identities even though cancellation's strict DTO needs only the intent ID.
        $query->intent($request->user(), $obligation, $intent);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($request->user(), $key, RefundHttpInput::cancellation($this->body($request, true), $intent));

        return $this->command($request, CancelPayoutIntent::OPERATION, $key, $result);
    }

    /** @return array<string,mixed> */
    private function body(Request $request, bool $validatedKey = false): array
    {
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();
        if ($validatedKey) {
            unset($body['request_key']);
        }

        return $body;
    }

    /** @param array<string,mixed> $result */
    private function command(Request $request, string $operation, string $key, array $result): JsonResponse
    {
        return ApiResponse::command(new CommandContext($request->user()->id, $operation, $key, $result['site_id']), $result);
    }
}
