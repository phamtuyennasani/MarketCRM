<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\ReturnReviewAccess;
use App\Support\Crm\ReturnReviewCsv;
use App\Support\Crm\ReturnReviewFilters;
use App\Support\Crm\ReturnReviewReadModel;
use App\Support\Errors\DomainError;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class ReturnReviewController extends Controller
{
    public function __construct(private OfficeSiteScope $office, private ReturnReviewAccess $access,
        private ReturnReviewFilters $filters, private ReturnReviewReadModel $returns) {}

    public function show(Request $request): Response
    {
        $actor = $this->office->actor($request);
        $filters = $this->filters->parse($request->query());
        $scope = $this->access->scope($actor, $filters['site_id']);
        $permissions = $this->access->pagePermissions($actor);
        $this->access->assertCurrent($actor, $scope);

        return Inertia::render('Crm/ReturnReview', ['user' => $actor->only(['id', 'name', 'username']),
            'initialFilters' => $filters, ...$permissions]);
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $filters = $this->filters->parse($request->query());
        $scope = $this->access->scope($actor, $filters['site_id']);
        $data = $this->returns->read($actor, $filters);
        $decorate = static function (array $case): array {
            $case['customer_ledger_url'] = null;
            if ($case['financial_available'] && $case['customer_available'] && $case['customer'] !== null
                && in_array($case['customer']['type'] ?? $case['customer_kind'] ?? null, ['WHOLESALE', 'RETAIL'], true)) {
                $case['customer_ledger_url'] = '/crm/customers/'.$case['customer']['id'].'?'.http_build_query([
                    'site_id' => $case['site']['id']]);
            }

            return $case;
        };
        $data['records']['rows'] = array_map($decorate, $data['records']['rows']);
        $data['detail'] = $data['detail'] === null ? null : $decorate($data['detail']);
        $data['void_queue'] = $data['void_queue'] === null ? null : $decorate($data['void_queue']);
        $data['cash_review_url'] = $scope['payment_site_ids'] !== [] || $scope['cash_site_ids'] !== [] ? '/crm/payment-receipts' : null;
        $this->access->assertCurrent($actor, $scope);

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function sites(Request $request): JsonResponse
    {
        return response()->json($this->returns->lookup($this->office->actor($request), $this->filters->lookup($request->query())))
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, ReturnReviewCsv $csv): HttpResponse
    {
        $actor = $this->office->actor($request);
        $values = $request->validate(['expected_source_fingerprint' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D']]);
        $input = $request->query();
        unset($input['expected_source_fingerprint']);
        $filters = $this->filters->parse($input);
        $filters['selected_id'] = null;
        $filters['page'] = 1;
        $data = $this->returns->read($actor, $filters, forExport: true);
        if (! hash_equals($values['expected_source_fingerprint'], $data['source_fingerprint'])) {
            return ApiResponse::exception(new DomainError('RETURN_REVIEW_SOURCE_CHANGED',
                'Hồ sơ trả hàng, tiền thực chi hoặc quyền đã thay đổi. Tải lại trước khi xuất CSV.', 409), $request)
                ->header('Cache-Control', 'private, no-store');
        }
        $contents = $csv->contents($data);
        $this->access->assertCurrent($actor, $data['_access_scope']);

        return response($contents, 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="tra-hang-can-no.csv"', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff']);
    }
}
