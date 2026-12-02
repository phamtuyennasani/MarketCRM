<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\PurchasePlan;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Modules\Purchasing\Queries\PurchasePlanQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;

final class PurchasePlansController extends Controller
{
    public function index(Request $request, PurchasePlanQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($request->user(), $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $filters);
    }

    public function show(Request $request, string $plan, PurchasePlanQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $plan)]);
    }

    public function store(Request $request, PurchasePlanCommands $commands): JsonResponse
    {
        return $this->save($request, $commands);
    }

    public function update(Request $request, string $plan, PurchasePlanCommands $commands): JsonResponse
    {
        return $this->save($request, $commands, $plan);
    }

    public function send(Request $request, string $plan, PurchasePlanCommands $commands): JsonResponse
    {
        return $this->transition($request, $plan, $commands, 'send');
    }

    public function cancel(Request $request, string $plan, PurchasePlanCommands $commands): JsonResponse
    {
        return $this->transition($request, $plan, $commands, 'cancel');
    }

    public function closeShort(Request $request, string $plan, PurchasePlanCommands $commands): JsonResponse
    {
        return $this->transition($request, $plan, $commands, 'closeShort');
    }

    public function copy(Request $request, string $plan, PurchasePlanCommands $commands): JsonResponse
    {
        return $this->transition($request, $plan, $commands, 'copy');
    }

    private function save(Request $request, PurchasePlanCommands $commands, ?string $id = null): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $result = $commands->save($request->user(), $key, $this->body($request), $id);

        return $this->commandResponse($request, $key, 'save', $result);
    }

    private function transition(Request $request, string $id, PurchasePlanCommands $commands, string $action): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $data = $this->body($request);
        $result = match ($action) {
            'send' => $commands->send($request->user(), $id, $key, $data),
            'cancel' => $commands->cancel($request->user(), $id, $key, $data),
            'closeShort' => $commands->closeShort($request->user(), $id, $key, $data),
            'copy' => $commands->copy($request->user(), $id, $key, $data),
            default => throw new LogicException('Unsupported purchase-plan transition.'),
        };

        return $this->commandResponse($request, $key, $action === 'closeShort' ? 'close-short' : $action, $result);
    }

    /** @param array<string, mixed> $result */
    private function commandResponse(Request $request, string $key, string $action, array $result): JsonResponse
    {
        $plan = PurchasePlan::query()->whereKey($result['document_id'])->firstOrFail();

        return ApiResponse::command(new CommandContext($request->user()->id, 'purchasing.purchase-plan.'.$action, $key, $plan->site_id), $result);
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $data = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($data['request_key']);

        return $data;
    }
}
