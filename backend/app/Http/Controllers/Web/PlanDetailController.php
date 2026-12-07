<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\PlanDetailAccess;
use App\Support\Crm\PlanDetailReadModel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PlanDetailController extends Controller
{
    public function __construct(private readonly OfficeSiteScope $office, private readonly PlanDetailAccess $access, private readonly PlanDetailReadModel $details) {}

    public function plan(Request $request, string $plan): Response
    {
        return $this->show($request, 'PLAN', $plan);
    }

    public function receipt(Request $request, string $receipt): Response
    {
        return $this->show($request, 'RECEIPT', $receipt);
    }

    public function planData(Request $request, string $plan): JsonResponse
    {
        return $this->data($request, 'PLAN', $plan);
    }

    public function receiptData(Request $request, string $receipt): JsonResponse
    {
        return $this->data($request, 'RECEIPT', $receipt);
    }

    private function show(Request $request, string $kind, string $id): Response
    {
        $this->noQuery($request);
        $actor = $this->office->actor($request);
        try {
            $scope = $this->access->scope($actor, $kind, $id);
            $navigation = $this->access->pagePermissions($actor, $scope);
        } catch (AuthorizationException $error) {
            abort(403, $error->getMessage());
        }
        $prefix = $kind === 'PLAN' ? '/crm/purchase-plans/' : '/crm/goods-receipts/';

        return Inertia::render('Crm/PlanDetail', ['user' => $actor->only(['id', 'name', 'username']), 'kind' => $kind,
            'documentId' => $id, 'dataUrl' => $prefix.$id.'/stitch-data', ...$navigation]);
    }

    private function data(Request $request, string $kind, string $id): JsonResponse
    {
        $this->noQuery($request);
        try {
            $data = $this->details->read($this->office->actor($request), $kind, $id);
        } catch (AuthorizationException $error) {
            abort(403, $error->getMessage());
        }

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    private function noQuery(Request $request): void
    {
        foreach (array_keys($request->query()) as $field) {
            throw ValidationException::withMessages([$field => 'Chi tiết chứng từ chỉ đọc đúng mã trên đường dẫn, không nhận bộ lọc khác.']);
        }
    }
}
