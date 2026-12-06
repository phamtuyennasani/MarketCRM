<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Crm\LotPricingAccess;
use App\Support\Crm\LotPricingCsv;
use App\Support\Crm\LotPricingFilters;
use App\Support\Crm\LotPricingReadModel;
use App\Support\Errors\DomainError;
use App\Support\Http\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class LotPricingPageController extends Controller
{
    public function __construct(private OfficeSiteScope $scope, private LotPricingAccess $access,
        private LotPricingFilters $filters, private LotPricingReadModel $pricing, private ReadSnapshot $snapshot) {}

    public function index(Request $request): Response
    {
        $actor = $this->scope->actor($request);
        $filters = $this->filters->parse($request->query());
        $sites = $this->access->sites($actor, $filters['site_id']);
        $grants = $this->access->grants($actor, $sites);
        $suppliers = count($grants['suppliers.view']) === count($sites);
        if ($filters['supplier_id'] !== null && ! $suppliers) {
            throw new AuthorizationException('Bạn không có quyền lọc nhà cung cấp trong phạm vi này.');
        }
        $stock = count($grants['stock.view']) === count($sites);
        $filters['include_sold_out'] = $filters['include_sold_out'] || ! $stock;
        $selected = $this->snapshot->run(fn (Connection $db): array => [
            'site' => $filters['site_id'] === null ? null : $db->table('sites')->where('id', $filters['site_id'])->first(['id', 'name']),
            'supplier' => $filters['supplier_id'] === null ? null : $db->table('suppliers')->where('id', $filters['supplier_id'])->first(['id', 'name']),
        ]);
        $this->access->assertCurrent($actor, $sites, $grants);

        return Inertia::render('Crm/LotPricing', ['user' => $actor->only(['name', 'username', 'email']),
            'initialFilters' => $filters, 'initialSiteOption' => $selected['site'] === null ? null : ['id' => $selected['site']->id, 'label' => $selected['site']->name],
            'initialSupplierOption' => $selected['supplier'] === null ? null : ['id' => $selected['supplier']->id, 'label' => $selected['supplier']->name],
            'canFilterSuppliers' => $suppliers, 'canFilterSoldOut' => $stock, ...$this->access->pagePermissions($actor)]);
    }

    public function data(Request $request): JsonResponse
    {
        return response()->json($this->pricing->read($this->scope->actor($request), $this->filters->parse($request->query())))
            ->header('Cache-Control', 'private, no-store');
    }

    public function sites(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $sites = $this->access->sites($actor);
        $values = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000000']]);
        $result = $this->snapshot->run(function (Connection $db) use ($sites, $values): array {
            $query = $db->table('sites')->whereIn('id', $sites);
            $this->search($query, ['name', 'code'], $values['search'] ?? '');
            $rows = $query->orderBy('code')->orderBy('id')->paginate(20, ['id', 'name'], 'page', (int) ($values['page'] ?? 1));

            return ['data' => array_map(fn ($row): array => ['id' => $row->id, 'label' => $row->name], $rows->items()),
                'pagination' => ['page' => $rows->currentPage(), 'last_page' => $rows->lastPage()]];
        });
        $this->access->assertCurrent($actor, $sites, []);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function suppliers(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $values = $request->validate(['site_id' => ['nullable', 'uuid'], 'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000']]);
        $sites = $this->access->sites($actor, $values['site_id'] ?? null);
        $grants = $this->access->grants($actor, $sites);
        if (count($grants['suppliers.view']) !== count($sites)) {
            throw new AuthorizationException('Bạn không có quyền xem nhà cung cấp trên toàn bộ sạp đã chọn.');
        }
        $result = $this->snapshot->run(function (Connection $db) use ($sites, $values): array {
            $query = $db->table('suppliers')->whereIn('id', $db->table('lots')->where(fn (Builder $q) => $this->pricing->related($q, $sites))->select('supplier_id'));
            $this->search($query, ['name', 'code'], $values['search'] ?? '');
            $rows = $query->orderBy('code')->orderBy('id')->paginate(20, ['id', 'name'], 'page', (int) ($values['page'] ?? 1));

            return ['data' => array_map(fn ($row): array => ['id' => $row->id, 'label' => $row->name], $rows->items()),
                'pagination' => ['page' => $rows->currentPage(), 'last_page' => $rows->lastPage()]];
        });
        $this->access->assertCurrent($actor, $sites, $grants);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, LotPricingCsv $csv): HttpResponse
    {
        $values = $request->validate(['expected_source_fingerprint' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D']]);
        $query = $request->query();
        unset($query['expected_source_fingerprint']);
        $data = $this->pricing->read($this->scope->actor($request), $this->filters->parse($query), forExport: true);
        if (! hash_equals($values['expected_source_fingerprint'], $data['source_fingerprint'])) {
            return ApiResponse::exception(new DomainError('LOT_PRICING_SOURCE_CHANGED', 'Giá lô hoặc dữ liệu liên quan đã thay đổi. Vui lòng tải lại trước khi xuất CSV.', 409), $request)
                ->header('Cache-Control', 'private, no-store');
        }

        return response($csv->contents($data), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="gia-lo.csv"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @param list<literal-string> $columns */
    private function search(Builder $query, array $columns, string $search): void
    {
        if ($search === '') {
            return;
        }
        $like = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $search).'%';
        $query->where(function (Builder $query) use ($columns, $like): void {
            foreach ($columns as $column) {
                $query->orWhereRaw('CONVERT('.$column." USING utf8mb4) LIKE ? ESCAPE '='", [$like]);
            }
        });
    }
}
