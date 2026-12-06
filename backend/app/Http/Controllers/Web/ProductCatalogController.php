<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\ProductCatalogAccess;
use App\Support\Crm\ProductCatalogCsv;
use App\Support\Crm\ProductCatalogFilters;
use App\Support\Crm\ProductCatalogReadModel;
use App\Support\Errors\DomainError;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class ProductCatalogController extends Controller
{
    public function __construct(private OfficeSiteScope $scope, private ProductCatalogAccess $access,
        private ProductCatalogFilters $filters, private ProductCatalogReadModel $products) {}

    public function show(Request $request): Response
    {
        $actor = $this->scope->actor($request);
        $filters = $this->filters->parse($request->query());

        return Inertia::render('Crm/ProductCatalog', ['user' => $actor->only(['id', 'name', 'username']),
            'initialFilters' => $filters, ...$this->access->pagePermissions($actor)]);
    }

    public function data(Request $request): JsonResponse
    {
        return response()->json($this->products->read($this->scope->actor($request), $this->filters->parse($request->query())))
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, ProductCatalogCsv $csv): HttpResponse
    {
        $actor = $this->scope->actor($request);
        $values = $request->validate(['expected_source_fingerprint' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D']]);
        $query = $request->query();
        unset($query['expected_source_fingerprint']);
        $data = $this->products->read($actor, $this->filters->parse($query), forExport: true);
        if (! hash_equals($values['expected_source_fingerprint'], $data['source_fingerprint'])) {
            return ApiResponse::exception(new DomainError('PRODUCT_CATALOG_SOURCE_CHANGED', 'Danh mục hoặc sản lượng đã thay đổi. Vui lòng tải lại trước khi xuất CSV.', 409), $request)
                ->header('Cache-Control', 'private, no-store');
        }
        $contents = $csv->contents($data);
        $this->access->assertCurrent($actor, $data['_access_scope']);

        return response($contents, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="san-pham.csv"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
