<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\SupplierManagementAccess;
use App\Support\Crm\SupplierManagementFilters;
use App\Support\Crm\SupplierManagementReadModel;
use App\Support\Crm\SupplierSaveIntent;
use App\Support\Crm\SupplierSaveResultLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class SupplierManagementController extends Controller
{
    public function __construct(private OfficeSiteScope $office, private SupplierManagementAccess $access,
        private SupplierManagementFilters $filters, private SupplierManagementReadModel $suppliers) {}

    public function show(Request $request): Response
    {
        $actor = $this->office->actor($request);
        $scope = $this->access->scope($actor);
        $record = $request->route('record');
        if ($record === 'create') {
            $this->access->authorizeWrite($actor);
        }
        $input = $request->query();
        if (is_string($record)) {
            $input['supplier_id'] = $record === 'create' ? null : $record;
        }
        $filters = $this->filters->parse($input);
        $navigation = $this->access->pagePermissions($actor);
        $this->access->assertCurrent($actor, $scope);

        return Inertia::render('Crm/Suppliers', ['user' => $actor->only(['id', 'name', 'username']),
            'initialFilters' => $filters, 'isCreate' => $record === 'create', ...$navigation]);
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);

        return $this->json($this->suppliers->read($actor, $this->filters->parse($request->query())));
    }

    public function prepare(Request $request, SupplierSaveIntent $intent): JsonResponse
    {
        return $this->json($intent->prepare($this->office->actor($request), $request->json()->all()));
    }

    public function recover(Request $request, SupplierSaveResultLookup $lookup): JsonResponse
    {
        $result = $lookup->read($this->office->actor($request), $request->query());

        return $this->json($result['body'], $result['status']);
    }

    /** @param array<string,mixed> $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
