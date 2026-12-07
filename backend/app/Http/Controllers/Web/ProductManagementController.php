<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\ProductImageUploadIntent;
use App\Support\Crm\ProductImageUploadResultLookup;
use App\Support\Crm\ProductManagementAccess;
use App\Support\Crm\ProductManagementFilters;
use App\Support\Crm\ProductManagementReadModel;
use App\Support\Crm\ProductManagementSaveIntent;
use App\Support\Crm\ProductManagementSaveResultLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ProductManagementController extends Controller
{
    public function __construct(private OfficeSiteScope $office, private ProductManagementAccess $access,
        private ProductManagementFilters $filters, private ProductManagementReadModel $products) {}

    public function browse(Request $request): Response
    {
        return $this->page($request, null, false);
    }

    public function record(Request $request, string $record): Response
    {
        abort_unless($record === 'create' || Str::isUuid($record), 404);

        return $this->page($request, $record === 'create' ? null : strtolower($record), $record === 'create');
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);

        return $this->json($this->products->read($actor, $this->filters->parse($request->query())));
    }

    public function categories(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);

        return $this->json($this->products->categories($actor, $this->filters->categoryLookup($request->query())));
    }

    public function savePrepare(Request $request, ProductManagementSaveIntent $intent): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorizeWrite($actor);
        $this->withoutQuery($request);

        return $this->json($intent->prepare($actor, $request->json()->all()));
    }

    public function saveRecover(Request $request, ProductManagementSaveResultLookup $lookup): JsonResponse
    {
        $result = $lookup->read($this->office->actor($request), $request->query());

        return $this->json($result['body'], $result['status']);
    }

    public function imagePrepare(Request $request, ProductImageUploadIntent $intent): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorizeWrite($actor);
        $this->withoutQuery($request);

        return $this->json($intent->prepare($actor, $request->all()));
    }

    public function imageRecover(Request $request, ProductImageUploadResultLookup $lookup): JsonResponse
    {
        $result = $lookup->read($this->office->actor($request), $request->query());

        return $this->json($result['body'], $result['status']);
    }

    private function page(Request $request, ?string $id, bool $create): Response
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);
        if ($create) {
            $this->access->authorizeWrite($actor);
        }
        $filters = $this->filters->parse($request->query());
        if ($id !== null || $create) {
            $filters['product_id'] = $id;
        }
        // The route may select a record outside the current list page/filter.
        // Verify requested existence in the same authorized read projection.
        if ($filters['product_id'] !== null) {
            $this->products->read($actor, $filters);
        }
        $scope = $this->access->scope($actor);
        $navigation = $this->access->pagePermissions($actor);
        $this->access->assertCurrent($actor, $scope);

        return Inertia::render('Crm/ProductManagement', ['user' => $actor->only(['id', 'name', 'username']),
            'initialFilters' => $filters, 'isCreate' => $create, ...$navigation]);
    }

    private function withoutQuery(Request $request): void
    {
        foreach (array_keys($request->query()) as $field) {
            throw ValidationException::withMessages([(string) $field => 'Lưu danh mục chung không nhận bộ lọc hoặc phạm vi sạp.']);
        }
    }

    /** @param array<string,mixed> $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
