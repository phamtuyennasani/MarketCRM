<?php

declare(strict_types=1);

namespace App\Http\Controllers\Office\V1;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\CatalogQuery;
use App\Modules\Catalog\CatalogResource;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Modules\Receivables\Queries\CustomerProfileQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CatalogController extends Controller
{
    public function __construct(
        private OfficeSiteScope $scope,
        private CatalogQuery $query,
        private CatalogAccess $access,
        private SaveCatalogEntry $save,
        private CustomerProfileQuery $profiles,
    ) {}

    public function index(Request $request, string $kind): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $catalogKind = $this->kind($kind);
        $siteId = $this->siteId($request);
        $filters = $this->query->filters($request->query(), $siteId);
        $parameters = PageParameters::fromRequest($request);
        $rows = $this->query->builder($actor, $catalogKind, $filters)->paginate($parameters->perPage, ['*'], 'page', $parameters->page);

        return ApiResponse::paginated(
            $rows->getCollection()->map(static fn ($record): array => CatalogResource::entry($catalogKind, $record, $siteId))->all(),
            $rows->total(),
            $parameters,
            $filters,
            permissions: ['create' => $this->access->canCreate($actor, $catalogKind, $siteId), 'manage' => $this->access->canManage($actor, $catalogKind)],
            complete: true,
        );
    }

    public function show(Request $request, string $id, string $kind): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $catalogKind = $this->kind($kind);
        $siteId = $this->siteId($request);
        $this->access->authorizeView($actor, $catalogKind, $siteId);
        $record = $catalogKind->model()::query()->findOrFail($id);

        return response()->json(['data' => CatalogResource::entry($catalogKind, $record, $siteId)]);
    }

    public function store(Request $request, string $kind): JsonResponse
    {
        return $this->saveEntry($request, $kind);
    }

    public function update(Request $request, string $id, string $kind): JsonResponse
    {
        return $this->saveEntry($request, $kind, $id);
    }

    public function customerProfile(Request $request, string $customer): JsonResponse
    {
        $actor = $this->scope->actor($request);

        return response()->json(['data' => $this->profiles->show($actor, $customer, $request->query())]);
    }

    private function saveEntry(Request $request, string $kind, ?string $id = null): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $catalogKind = $this->kind($kind);
        $key = IdempotencyKey::fromRequest($request);
        $siteId = $this->siteId($request);
        $payload = $this->scope->body($request);
        unset($payload['site_id']);
        $result = $this->save->handle($actor, $catalogKind, $payload, $key, $id, $siteId);

        return ApiResponse::command(new CommandContext($actor->id, 'catalog.'.$catalogKind->value.'.save', $key, $siteId), $result);
    }

    private function kind(string $kind): CatalogKind
    {
        $resolved = CatalogKind::tryFrom($kind);
        abort_if($resolved === null, 404);

        return $resolved;
    }

    private function siteId(Request $request): ?string
    {
        return $request->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? null;
    }
}
