<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\CatalogQuery;
use App\Modules\Catalog\CatalogResource;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class CatalogController extends Controller
{
    protected const string KIND = '';

    public function index(Request $request, CatalogQuery $query, CatalogAccess $access): JsonResponse
    {
        $kind = CatalogKind::from(static::KIND);
        $siteId = $this->siteId($request);
        $filters = $query->filters($request->query(), $siteId);
        $parameters = PageParameters::fromRequest($request);
        $rows = $query->builder($request->user(), $kind, $filters)->paginate($parameters->perPage, ['*'], 'page', $parameters->page);

        return ApiResponse::paginated($rows->getCollection()->map(fn ($record) => CatalogResource::entry($kind, $record, $siteId))->all(),
            $rows->total(), $parameters, $filters,
            permissions: ['create' => $access->canCreate($request->user(), $kind, $siteId), 'manage' => $access->canManage($request->user(), $kind)], complete: true);
    }

    public function show(Request $request, string $id, CatalogAccess $access): JsonResponse
    {
        $kind = CatalogKind::from(static::KIND);
        $siteId = $this->siteId($request);
        $access->authorizeView($request->user(), $kind, $siteId);
        $record = $kind->model()::query()->findOrFail($id);

        return response()->json(['data' => CatalogResource::entry($kind, $record, $siteId)]);
    }

    public function store(Request $request, SaveCatalogEntry $save): JsonResponse
    {
        return $this->save($request, $save);
    }

    public function update(Request $request, string $id, SaveCatalogEntry $save): JsonResponse
    {
        return $this->save($request, $save, $id);
    }

    private function save(Request $request, SaveCatalogEntry $save, ?string $id = null): JsonResponse
    {
        $requestKey = IdempotencyKey::fromRequest($request);
        $kind = CatalogKind::from(static::KIND);
        $siteId = $this->siteId($request);
        $result = $save->handle($request->user(), $kind, $request->except(['request_key', 'site_id']), $requestKey, $id, $siteId);

        return ApiResponse::command(new CommandContext($request->user()->id, 'catalog.'.$kind->value.'.save', $requestKey, $siteId), $result);
    }

    private function siteId(Request $request): ?string
    {
        return $request->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? null;
    }
}
