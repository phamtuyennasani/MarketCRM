<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Crm\InventoryStockAccess;
use App\Support\Crm\InventoryStockCsv;
use App\Support\Crm\InventoryStockFilters;
use App\Support\Crm\InventoryStockReadModel;
use App\Support\Crm\StockAdjustmentHistoryReadModel;
use App\Support\Errors\DomainError;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class InventoryStockController extends Controller
{
    public function __construct(private OfficeSiteScope $office, private InventoryStockAccess $access,
        private InventoryStockFilters $filters, private InventoryStockReadModel $stock) {}

    public function show(Request $request, ReadSnapshot $snapshots, StockAdjustmentHistoryReadModel $history): Response
    {
        $actor = $this->office->actor($request);
        $attention = $request->validate(['condition' => ['nullable', Rule::in(['SELLABLE', 'HOLD'])]])['condition'] ?? null;
        $query = $request->query();
        $linkedId = $request->validate(['linked_adjustment_id' => ['nullable', 'uuid']])['linked_adjustment_id'] ?? null;
        unset($query['condition'], $query['linked_adjustment_id']);
        $filters = $this->filters->parse($query);
        // Preserve admission for the existing page URL. The new private data
        // adapter separately masks out-of-scope detail and filter targets.
        $admission = $this->access->scope($actor);
        abort_unless($filters['site_id'] === null || in_array($filters['site_id'], $admission['all_site_ids'], true), 403);
        $scope = $this->access->scope($actor, $filters['site_id']);
        $linked = $linkedId === null ? null : $history->detail($actor, strtolower($linkedId));
        abort_if($linked !== null && $filters['site_id'] !== null && $linked['site_id'] !== $filters['site_id'], 404);
        $selected = $filters['site_id'] === null ? null : $snapshots->run(fn (Connection $db): ?object => $db->table('sites')
            ->whereIn('id', $scope['site_ids'])->where('id', $filters['site_id'])->first(['id', 'code', 'name']));
        $this->access->assertCurrent($actor, $scope);

        return Inertia::render('Crm/InventoryStock', ['user' => $actor->only(['id', 'name', 'username']), 'canViewStock' => true,
            'initialFilters' => $filters, 'initialAttention' => $attention,
            'linkedAdjustment' => $linked,
            'initialSiteOption' => $selected === null ? null : ['id' => $selected->id, 'label' => $selected->code.' · '.$selected->name],
            'selectedSite' => $selected === null ? null : (array) $selected,
            'filters' => ['site_id' => $filters['site_id'] ?? '', 'condition' => $attention ?? '', 'page' => $filters['page']],
            ...$this->access->pagePermissions($actor)]);
    }

    public function data(Request $request): JsonResponse
    {
        return response()->json($this->stock->read($this->office->actor($request), $this->filters->parse($request->query())))
            ->header('Cache-Control', 'private, no-store');
    }

    public function sites(Request $request, ReadSnapshot $snapshots): JsonResponse
    {
        return $this->lookup($request, $snapshots, false);
    }

    public function products(Request $request, ReadSnapshot $snapshots): JsonResponse
    {
        return $this->lookup($request, $snapshots, true);
    }

    public function export(Request $request, InventoryStockCsv $csv): HttpResponse
    {
        $actor = $this->office->actor($request);
        $values = $request->validate(['expected_source_fingerprint' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D']]);
        $query = $request->query();
        unset($query['expected_source_fingerprint']);
        $filters = $this->filters->parse($query);
        // CSV represents all matched product/site rows. A stale detail selection
        // must not turn a source-change conflict into an unrelated detail 404.
        $filters['detail_product_id'] = null;
        $filters['detail_site_id'] = null;
        $data = $this->stock->read($actor, $filters, forExport: true);
        if (! hash_equals($values['expected_source_fingerprint'], $data['source_fingerprint'])) {
            return ApiResponse::exception(new DomainError('INVENTORY_STOCK_SOURCE_CHANGED', 'Tồn kho hoặc quyền đã thay đổi. Vui lòng tải lại trước khi xuất CSV.', 409), $request)
                ->header('Cache-Control', 'private, no-store');
        }
        $contents = $csv->contents($data);
        $this->access->assertCurrent($actor, $data['_access_scope']);

        return response($contents, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="ton-kho-theo-sap.csv"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function lookup(Request $request, ReadSnapshot $snapshots, bool $products): JsonResponse
    {
        $actor = $this->office->actor($request);
        $scope = $this->access->scope($actor);
        $filters = $this->filters->lookup($request->query());
        $result = $snapshots->run(function (Connection $db) use ($scope, $filters, $products): array {
            $query = $products ? $db->table('products')->whereExists(static function (Builder $q) use ($scope): void {
                $q->selectRaw('1')->from('stock_balances as sb')->join('stock_locations as sl', 'sl.id', '=', 'sb.location_id')
                    ->join('lots as l', 'l.id', '=', 'sb.lot_id')->whereColumn('l.product_id', 'products.id')
                    ->where('sl.type', 'SITE')->whereIn('sl.site_id', $scope['all_site_ids']);
            }) : $db->table('sites')->whereIn('id', $scope['site_ids']);
            if ($filters['search'] !== '') {
                $needle = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $query->where(static fn (Builder $q) => $q->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '!'", [$needle])->orWhereRaw("name LIKE ? ESCAPE '!'", [$needle]));
            }
            $total = $query->count();
            $last = max(1, (int) ceil($total / 20));
            $page = min($filters['page'], $last);
            $rows = $query->orderBy('code')->orderBy('id')->offset(($page - 1) * 20)->limit(20)->get(['id', 'code', 'name']);

            return ['data' => $rows->map(fn ($row): array => ['id' => $row->id, 'label' => $row->code.' · '.$row->name])->all(),
                'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 20]];
        });
        $this->access->assertCurrent($actor, $scope);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
