<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Models\Site;
use App\Modules\Inventory\Queries\InventoryFilters;
use App\Modules\Inventory\Queries\InventoryQuery;
use App\Support\Http\ApiResponse;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class InventoryPageController extends Controller
{
    public function __construct(private OfficeSiteScope $scope) {}

    public function index(Request $request, InventoryFilters $filters): Response
    {
        $actor = $this->scope->actor($request);
        $values = $filters->stock($request->query(), false, false, true);
        $this->scope->resolveSites($actor, ['stock.view'], $values['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $selected = isset($values['site_id']) ? Site::query()->findOrFail($values['site_id']) : null;

        return Inertia::render('Inventory/Index', [
            'user' => $actor->only(['name', 'username', 'email']),
            'canViewStock' => true,
            'filters' => ['site_id' => $values['site_id'] ?? '', 'condition' => $values['condition'] ?? '', 'page' => $page->page],
            'selectedSite' => $selected?->only(['id', 'code', 'name']),
        ]);
    }

    public function data(Request $request, InventoryFilters $filters, InventoryQuery $inventory): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $values = $filters->stock($request->query(), false, false, true);
        $ids = $this->scope->resolveSites($actor, ['stock.view'], $values['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $inventory->productBalancesForSites($actor, $ids, $values, $page);
        $sites = Site::query()->whereIn('id', array_column($result['data'], 'site_id'))->get(['id', 'code', 'name'])->keyBy('id');
        $rows = array_map(fn (array $row): array => [...$row, 'site' => $sites->get($row['site_id'])?->only(['id', 'code', 'name'])], $result['data']);
        $payload = ApiResponse::paginated($rows, $result['total'], $page, $values)->getData(true);

        return response()->json([...$payload, 'summary' => $result['summary']])->header('Cache-Control', 'private, no-store');
    }

    public function sites(Request $request): JsonResponse
    {
        $values = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $ids = $this->scope->resolveSites($this->scope->actor($request), ['stock.view']);
        $query = Site::query()->whereIn('id', $ids);
        if (($values['search'] ?? '') !== '') {
            $search = '%'.addcslashes($values['search'], '%_\\').'%';
            $query->where(fn ($query) => $query->where('name', 'like', $search)->orWhere('code', 'like', $search));
        }
        $sites = $query->orderBy('code')->orderBy('id')->paginate(20, ['id', 'code', 'name']);

        return response()->json(['data' => $sites->items(), 'hasMore' => $sites->hasMorePages()])->header('Cache-Control', 'private, no-store');
    }
}
