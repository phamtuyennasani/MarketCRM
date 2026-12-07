<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\PurchasePlanCreateReadModel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PurchasePlanCreateController extends Controller
{
    public function __construct(private readonly OfficeSiteScope $office, private readonly PurchasePlanCreateReadModel $plans) {}

    public function show(Request $request): Response
    {
        $actor = $this->office->actor($request);

        try {
            $page = $this->plans->page($actor, $this->siteId($request, false));
        } catch (AuthorizationException $error) {
            abort(403, $error->getMessage());
        }

        return Inertia::render('Crm/PlanCreate', ['user' => $actor->only(['id', 'name', 'username']), ...$page]);
    }

    public function options(Request $request): JsonResponse
    {
        $siteId = $this->siteId($request, true);
        if ($siteId === null) {
            throw ValidationException::withMessages(['site_id' => 'Chọn sạp nhận để tải danh mục hợp lệ.']);
        }

        try {
            $options = $this->plans->options($this->office->actor($request), $siteId);
        } catch (AuthorizationException $error) {
            abort(403, $error->getMessage());
        }

        return response()->json($options)->header('Cache-Control', 'private, no-store');
    }

    private function siteId(Request $request, bool $required): ?string
    {
        foreach (array_keys($request->query()) as $key) {
            if ($key !== 'site_id') {
                throw ValidationException::withMessages([$key => 'Biểu mẫu tạo mới chỉ nhận sạp nhận, không nhận bản sao hoặc phiếu chỉnh sửa.']);
            }
        }
        $values = $request->validate(['site_id' => [$required ? 'required' : 'nullable', 'uuid']]);

        return isset($values['site_id']) ? strtolower($values['site_id']) : null;
    }
}
