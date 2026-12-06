<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Crm\PurchasingAccess;
use App\Support\Crm\PurchasingCsv;
use App\Support\Crm\PurchasingFilters;
use App\Support\Crm\PurchasingReadModel;
use App\Support\Errors\DomainError;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class PurchasingPageController extends Controller
{
    public function __construct(private OfficeSiteScope $scope, private PurchasingAccess $access,
        private PurchasingFilters $filters, private PurchasingReadModel $purchasing, private ReadSnapshot $snapshot) {}

    public function index(Request $request): Response
    {
        $actor = $this->scope->actor($request);
        $values = $this->filters->parse($request->query());
        $sites = $this->access->sites($actor, $values['site_id']);
        $selected = $values['site_id'] === null ? null : $this->snapshot->run(fn (Connection $db) => $db->table('sites')->where('id', $values['site_id'])->first(['id', 'name']));
        $this->access->assertCurrent($actor, $sites, []);

        return Inertia::render('Crm/PurchasePlans', ['user' => $actor->only(['name', 'username', 'email']),
            'initialFilters' => [...$values, 'site_id' => $values['site_id'] ?? ''],
            'initialSiteOption' => $selected === null ? null : ['id' => $selected->id, 'label' => $selected->name],
            ...$this->access->pagePermissions($actor)]);
    }

    public function data(Request $request): JsonResponse
    {
        return response()->json($this->purchasing->read($this->scope->actor($request), $this->filters->parse($request->query())))
            ->header('Cache-Control', 'private, no-store');
    }

    public function sites(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $sites = $this->access->sites($actor);
        $values = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000000']]);
        $result = $this->snapshot->run(function (Connection $db) use ($sites, $values): array {
            $query = $db->table('sites')->whereIn('id', $sites);
            if (($values['search'] ?? '') !== '') {
                $search = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $values['search']).'%';
                $query->where(fn ($q) => $q->whereRaw("CONVERT(name USING utf8mb4) LIKE ? ESCAPE '='", [$search])
                    ->orWhereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '='", [$search]));
            }
            $rows = $query->orderBy('code')->orderBy('id')->paginate(20, ['id', 'name'], 'page', (int) ($values['page'] ?? 1));

            return ['data' => array_map(fn ($row): array => ['id' => $row->id, 'label' => $row->name], $rows->items()),
                'pagination' => ['page' => $rows->currentPage(), 'last_page' => $rows->lastPage()]];
        });
        $this->access->assertCurrent($actor, $sites, []);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, PurchasingCsv $csv): HttpResponse
    {
        $values = $request->validate(['expected_source_fingerprint' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D']]);
        $query = $request->query();
        unset($query['expected_source_fingerprint']);
        $data = $this->purchasing->read($this->scope->actor($request), $this->filters->parse($query));
        if (! hash_equals($values['expected_source_fingerprint'], $data['source_fingerprint'])) {
            return ApiResponse::exception(new DomainError('PURCHASING_SOURCE_CHANGED', 'Dữ liệu phiếu nhập đã thay đổi. Vui lòng tải lại trước khi xuất CSV.', 409), $request)
                ->header('Cache-Control', 'private, no-store');
        }

        return response($csv->contents($data), 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="ke-hoach-phieu-nhap.csv"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
