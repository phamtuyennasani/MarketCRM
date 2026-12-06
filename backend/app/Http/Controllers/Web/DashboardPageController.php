<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Crm\DashboardAccess;
use App\Support\Crm\DashboardCsv;
use App\Support\Crm\DashboardFilters;
use App\Support\Crm\DashboardReadModel;
use App\Support\Errors\DomainError;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class DashboardPageController extends Controller
{
    public function __construct(private OfficeSiteScope $scope, private DashboardAccess $access,
        private DashboardFilters $filters, private DashboardReadModel $dashboard, private ReadSnapshot $snapshot) {}

    public function index(Request $request): Response
    {
        $actor = $this->scope->actor($request);
        $values = $this->filters->parse($request->query());

        return Inertia::render('Crm/Dashboard', ['user' => $actor->only(['name', 'username', 'email']),
            ...$this->dashboard->initial($actor, $values), ...$this->access->pagePermissions($actor)]);
    }

    public function data(Request $request): JsonResponse
    {
        $data = $this->dashboard->read($this->scope->actor($request), $this->filters->parse($request->query()));

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function sites(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $sites = $this->access->sites($actor);
        $values = $this->choiceParameters($request);
        $result = $this->snapshot->run(function (Connection $db) use ($sites, $values): array {
            $query = $db->table('sites')->whereIn('id', $sites);
            $this->search($query, ['name', 'code'], $values['search']);
            $rows = $query->orderBy('code')->orderBy('id')->paginate($values['per_page'], ['id', 'name'], 'page', $values['page']);

            return ['data' => array_map(fn ($row): array => ['id' => $row->id, 'label' => $row->name], $rows->items()),
                'pagination' => ['page' => $rows->currentPage(), 'last_page' => $rows->lastPage()]];
        });
        $this->access->assertCurrent($actor, $sites, []);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function periods(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $this->filters->parse($request->query());
        $sites = $this->access->sites($actor, $filters['site_id']);
        $values = $this->choiceParameters($request);
        $result = $this->snapshot->run(function (Connection $db) use ($sites, $filters, $values): array {
            $query = $this->dashboard->eligiblePeriods($db, $sites, $filters['as_of']);
            $this->search($query, ['p.label', 'p.code'], $values['search']);
            $rows = $query->orderByDesc('p.start_date')->orderBy('p.id')->paginate($values['per_page'], ['p.id', 'p.label'], 'page', $values['page']);

            return ['data' => array_map(fn ($row): array => ['id' => $row->id, 'label' => $row->label], $rows->items()),
                'pagination' => ['page' => $rows->currentPage(), 'last_page' => $rows->lastPage()]];
        });
        $this->access->assertCurrent($actor, $sites, []);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    /** A read-only file of the exact displayed snapshot; no financial/export records are written. */
    public function export(Request $request, DashboardCsv $csv): HttpResponse
    {
        $values = $request->validate(['expected_source_fingerprint' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D'],
            'as_of' => ['required', 'date']]);
        $data = $this->dashboard->read($this->scope->actor($request), $this->filters->parse($request->query()));
        if (! hash_equals($values['expected_source_fingerprint'], $data['source_fingerprint'])) {
            return ApiResponse::exception(new DomainError('DASHBOARD_SOURCE_CHANGED',
                'Dữ liệu đã thay đổi. Vui lòng tải lại Dashboard trước khi xuất CSV.', 409), $request)->header('Cache-Control', 'private, no-store');
        }

        return response($csv->contents($data), 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="dashboard.csv"', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return array{search:string,page:int,per_page:int} */
    private function choiceParameters(Request $request): array
    {
        $values = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return ['search' => $values['search'] ?? '', 'page' => (int) ($values['page'] ?? 1), 'per_page' => (int) ($values['per_page'] ?? 20)];
    }

    /** Escape LIKE metacharacters explicitly, independent of the SQL backslash mode.
     * @param  list<literal-string>  $columns
     */
    private function search(Builder $query, array $columns, string $search): void
    {
        if ($search === '') {
            return;
        }
        $like = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $search).'%';
        $query->where(function (Builder $where) use ($columns, $like): void {
            foreach ($columns as $column) {
                $where->orWhereRaw('CONVERT('.$column." USING utf8mb4) LIKE ? ESCAPE '='", [$like]);
            }
        });
    }
}
