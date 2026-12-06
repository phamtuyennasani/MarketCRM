<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Crm\CashReviewAccess;
use App\Support\Crm\CashReviewCsv;
use App\Support\Crm\CashReviewFilters;
use App\Support\Crm\CashReviewReadModel;
use App\Support\Errors\DomainError;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class CashReviewController extends Controller
{
    public function __construct(private OfficeSiteScope $scope, private CashReviewAccess $access,
        private CashReviewFilters $filters, private CashReviewReadModel $cash) {}

    public function show(Request $request): Response
    {
        $actor = $this->scope->actor($request);
        $filters = $this->filters->parse($request->query());
        $this->access->scope($actor, $filters['site_id']);

        return Inertia::render('Crm/CashReview', ['user' => $actor->only(['id', 'name', 'username']),
            'initialFilters' => $filters, ...$this->access->pagePermissions($actor)]);
    }

    public function data(Request $request): JsonResponse
    {
        return response()->json($this->cash->read($this->scope->actor($request), $this->filters->parse($request->query())))
            ->header('Cache-Control', 'private, no-store');
    }

    public function sites(Request $request, ReadSnapshot $snapshots): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $scope = $this->access->scope($actor);
        $filters = $this->filters->lookup($request->query());
        $result = $snapshots->run(function (Connection $db) use ($scope, $filters): array {
            $query = $db->table('sites')->whereIn('id', $scope['site_ids']);
            if ($filters['search'] !== '') {
                $needle = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $query->where(fn (Builder $q) => $q->whereRaw("code LIKE ? ESCAPE '!'", [$needle])->orWhereRaw("name LIKE ? ESCAPE '!'", [$needle]));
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

    public function export(Request $request, CashReviewCsv $csv): HttpResponse
    {
        $actor = $this->scope->actor($request);
        $values = $request->validate(['expected_source_fingerprint' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D']]);
        $query = $request->query();
        unset($query['expected_source_fingerprint']);
        $data = $this->cash->read($actor, $this->filters->parse($query), forExport: true);
        if (! hash_equals($values['expected_source_fingerprint'], $data['source_fingerprint'])) {
            return ApiResponse::exception(new DomainError('CASH_REVIEW_SOURCE_CHANGED', 'Phiếu hoặc trạng thái quỹ đã thay đổi. Vui lòng tải lại trước khi xuất CSV.', 409), $request)
                ->header('Cache-Control', 'private, no-store');
        }
        $contents = $csv->contents($data);
        $this->access->assertCurrent($actor, $data['_access_scope']);

        return response($contents, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="doi-soat-phieu-thu.csv"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
