<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Crm\CustomerDebtAccess;
use App\Support\Crm\CustomerDebtCsv;
use App\Support\Crm\CustomerDebtFilters;
use App\Support\Crm\CustomerDebtReadModel;
use App\Support\Errors\DomainError;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class CustomerDebtController extends Controller
{
    public function __construct(private OfficeSiteScope $scope, private CustomerDebtAccess $access,
        private CustomerDebtFilters $filters, private CustomerDebtReadModel $customers) {}

    public function show(Request $request): Response
    {
        $actor = $this->scope->actor($request);
        $filters = $this->filters->parse($request->query());
        $this->access->scope($actor, $filters['site_id']);

        return Inertia::render('Crm/CustomerDebt', ['user' => $actor->only(['id', 'name', 'username']),
            'initialFilters' => $filters, ...$this->access->pagePermissions($actor)]);
    }

    public function data(Request $request): JsonResponse
    {
        return response()->json($this->customers->read($this->scope->actor($request), $this->filters->parse($request->query())))
            ->header('Cache-Control', 'private, no-store');
    }

    public function sites(Request $request, ReadSnapshot $snapshots): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $scope = $this->access->scope($actor);
        // SearchSelect requests a fixed remote page size; it is not a main-page filter.
        $request->validate(['per_page' => ['sometimes', 'integer', 'in:20']]);
        $input = $request->query();
        unset($input['per_page']);
        $filters = $this->filters->parse($input);
        $result = $snapshots->run(function (Connection $db) use ($scope, $filters): array {
            $query = $db->table('sites')->whereIn('id', $scope['site_ids']);
            if ($filters['search'] !== '') {
                $needle = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $query->where(fn ($q) => $q->whereRaw("code LIKE ? ESCAPE '!'", [$needle])->orWhereRaw("name LIKE ? ESCAPE '!'", [$needle]));
            }
            $total = $query->count();
            $page = min($filters['page'], max(1, (int) ceil($total / 20)));
            $rows = $query->orderBy('code')->orderBy('id')->offset(($page - 1) * 20)->limit(20)->get(['id', 'code', 'name']);

            return ['data' => $rows->map(fn ($row): array => ['id' => $row->id, 'label' => $row->code.' · '.$row->name])->all(),
                'pagination' => ['page' => $page, 'last_page' => max(1, (int) ceil($total / 20)), 'total' => $total, 'per_page' => 20]];
        });
        $this->access->assertCurrent($actor, $scope);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, CustomerDebtCsv $csv): HttpResponse
    {
        $actor = $this->scope->actor($request);
        $values = $request->validate(['expected_source_fingerprint' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D']]);
        $query = $request->query();
        unset($query['expected_source_fingerprint']);
        $data = $this->customers->read($actor, $this->filters->parse($query), forExport: true);
        if (! hash_equals($values['expected_source_fingerprint'], $data['source_fingerprint'])) {
            return ApiResponse::exception(new DomainError('CUSTOMER_DEBT_SOURCE_CHANGED', 'Hồ sơ hoặc công nợ đã thay đổi. Vui lòng tải lại trước khi xuất CSV.', 409), $request)
                ->header('Cache-Control', 'private, no-store');
        }
        $contents = $csv->contents($data);
        $this->access->assertCurrent($actor, $data['_access_scope']);

        return response($contents, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="khach-si-cong-no.csv"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
