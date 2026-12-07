<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\StockAdjustmentCreateAccess;
use App\Support\Crm\StockAdjustmentHistoryAccess;
use App\Support\Crm\StockAdjustmentHistoryCsv;
use App\Support\Crm\StockAdjustmentHistoryFilters;
use App\Support\Crm\StockAdjustmentHistoryReadModel;
use App\Support\Errors\DomainError;
use App\Support\Http\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class StockAdjustmentHistoryController extends Controller
{
    public function __construct(private OfficeSiteScope $office, private StockAdjustmentHistoryAccess $access,
        private StockAdjustmentHistoryFilters $filters, private StockAdjustmentHistoryReadModel $history,
        private StockAdjustmentCreateAccess $writer) {}

    public function show(Request $request): Response
    {
        $actor = $this->office->actor($request);
        $filters = $this->filters->parse($request->query());
        $scope = $this->access->scope($actor, $filters['site_id']);
        $permissions = $this->access->pagePermissions($actor);
        $this->access->assertCurrent($actor, $scope);

        return Inertia::render('Crm/StockAdjustmentHistory', ['user' => $actor->only(['id', 'name', 'username']),
            'initialFilters' => $filters, ...$permissions]);
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $filters = $this->filters->parse($request->query());
        $scope = $this->access->scope($actor, $filters['site_id']);
        $data = $this->history->read($actor, $filters);
        $data['create_url'] = $this->writer->canEnter($actor) ? '/crm/stock-adjustments/create' : null;
        $decorate = function (array $document) use ($actor): array {
            $document['ledger_url'] = '/crm/inventory?'.http_build_query(['site_id' => $document['site_id'],
                'linked_adjustment_id' => $document['id']]).'#st-stock-linked-adjustment';
            try {
                $this->writer->scope($actor, $document['site_id']);
                $document['reference_url'] = '/crm/stock-adjustments/create?'.http_build_query([
                    'site_id' => $document['site_id'], 'reference_adjustment_id' => $document['id']]);
            } catch (AuthorizationException) {
                $document['reference_url'] = null;
            }

            return $document;
        };
        $data['records']['rows'] = array_map($decorate, $data['records']['rows']);
        $data['detail'] = $data['detail'] === null ? null : $decorate($data['detail']);
        // Decoration performs primary permission reads too; the historical
        // viewer scope must still be current at the final response boundary.
        $this->access->assertCurrent($actor, $scope);

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function sites(Request $request): JsonResponse
    {
        return response()->json($this->history->lookup($this->office->actor($request), $this->filters->lookup($request->query())))
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, StockAdjustmentHistoryCsv $csv): HttpResponse
    {
        $actor = $this->office->actor($request);
        $token = $request->validate(['expected_source_fingerprint' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D']]);
        $input = $request->query();
        unset($input['expected_source_fingerprint']);
        $filters = $this->filters->parse($input);
        $filters['selected_id'] = null;
        $filters['page'] = 1;
        $data = $this->history->read($actor, $filters, forExport: true);
        if (! hash_equals($token['expected_source_fingerprint'], $data['source_fingerprint'])) {
            return ApiResponse::exception(new DomainError('STOCK_ADJUSTMENT_HISTORY_SOURCE_CHANGED',
                'Lịch sử hoặc quyền đã thay đổi. Vui lòng tải lại trước khi xuất CSV.', 409), $request)
                ->header('Cache-Control', 'private, no-store');
        }
        $contents = $csv->contents($data);
        $this->access->assertCurrent($actor, $data['_access_scope']);

        return response($contents, 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="lich-su-dieu-chinh-ton.csv"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
