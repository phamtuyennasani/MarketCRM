<?php

declare(strict_types=1);

namespace App\Http\Controllers\Office\V1;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\PurchasePlan;
use App\Modules\Purchasing\Actions\PostAdminDirectReceipt;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Modules\Purchasing\Queries\GoodsReceiptQuery;
use App\Modules\Purchasing\Queries\PurchasePlanQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;

final class PurchasingController extends Controller
{
    public function __construct(
        private OfficeSiteScope $scope,
        private PurchasePlanQuery $plans,
        private GoodsReceiptQuery $receipts,
        private PurchasePlanCommands $commands,
        private PostAdminDirectReceipt $directReceipt,
    ) {}

    public function plans(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $this->plans->filters($request->query(), true);
        $siteIds = $this->scope->resolveSites($actor, ['purchase-plans.view', 'purchase-plans.manage'], $filters['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $this->plans->listing($actor, $filters, $page, $siteIds);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$filters, 'site_ids' => $siteIds]);
    }

    public function plan(Request $request, string $plan): JsonResponse
    {
        return response()->json(['data' => $this->plans->show($this->scope->actor($request), $plan)]);
    }

    public function storePlan(Request $request): JsonResponse
    {
        return $this->savePlan($request);
    }

    public function updatePlan(Request $request, string $plan): JsonResponse
    {
        return $this->savePlan($request, $plan);
    }

    public function sendPlan(Request $request, string $plan): JsonResponse
    {
        return $this->transitionPlan($request, $plan, 'send');
    }

    public function cancelPlan(Request $request, string $plan): JsonResponse
    {
        return $this->transitionPlan($request, $plan, 'cancel');
    }

    public function closeShortPlan(Request $request, string $plan): JsonResponse
    {
        return $this->transitionPlan($request, $plan, 'closeShort');
    }

    public function copyPlan(Request $request, string $plan): JsonResponse
    {
        return $this->transitionPlan($request, $plan, 'copy');
    }

    public function receivePlan(Request $request, string $plan): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $this->directReceipt->receivePlan($actor, $plan, $key, $this->scope->body($request));
        $receipt = GoodsReceipt::query()->whereKey($result['document_id'])->firstOrFail();

        return ApiResponse::command(new CommandContext($actor->id, PostAdminDirectReceipt::RECEIVE_PLAN_OPERATION, $key, $receipt->site_id), $result);
    }

    public function directReceipt(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $this->directReceipt->handle($actor, $key, $this->scope->body($request));
        $receipt = GoodsReceipt::query()->whereKey($result['document_id'])->firstOrFail();

        return ApiResponse::command(new CommandContext($actor->id, PostAdminDirectReceipt::OPERATION, $key, $receipt->site_id), $result);
    }

    public function receipts(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $this->receipts->filters($request->query(), true);
        $siteIds = $this->scope->resolveSites($actor, ['goods-receipts.view', 'goods-receipts.create'], $filters['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $this->receipts->listing($actor, $filters, $page, $siteIds);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$filters, 'site_ids' => $siteIds]);
    }

    public function receipt(Request $request, string $receipt): JsonResponse
    {
        return response()->json(['data' => $this->receipts->show($this->scope->actor($request), $receipt)]);
    }

    private function savePlan(Request $request, ?string $id = null): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $this->commands->save($actor, $key, $this->scope->body($request), $id);
        $plan = PurchasePlan::query()->whereKey($result['document_id'])->firstOrFail();

        return ApiResponse::command(new CommandContext($actor->id, 'purchasing.purchase-plan.save', $key, $plan->site_id), $result);
    }

    private function transitionPlan(Request $request, string $id, string $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $data = $this->scope->body($request);
        $result = match ($action) {
            'send' => $this->commands->send($actor, $id, $key, $data),
            'cancel' => $this->commands->cancel($actor, $id, $key, $data),
            'closeShort' => $this->commands->closeShort($actor, $id, $key, $data),
            'copy' => $this->commands->copy($actor, $id, $key, $data),
            default => throw new LogicException('Unsupported purchase-plan transition.'),
        };
        $plan = PurchasePlan::query()->whereKey($result['document_id'])->firstOrFail();

        return ApiResponse::command(new CommandContext($actor->id, 'purchasing.purchase-plan.'.($action === 'closeShort' ? 'close-short' : $action), $key, $plan->site_id), $result);
    }
}
