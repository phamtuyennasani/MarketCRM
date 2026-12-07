<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\RoleManagementAccess;
use App\Support\Crm\RoleManagementFilters;
use App\Support\Crm\RoleManagementReadModel;
use App\Support\Crm\RoleSaveIntent;
use App\Support\Crm\RoleSaveResultLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RoleManagementController extends Controller
{
    public function __construct(private OfficeSiteScope $office, private RoleManagementAccess $access,
        private RoleManagementFilters $filters, private RoleManagementReadModel $roles) {}

    public function show(Request $request): Response
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);
        $input = $request->query();
        $record = $request->route('record');
        if (is_string($record)) {
            $input['role_id'] = $record === 'create' ? null : $record;
        }
        $filters = $this->filters->parse($input);
        $navigation = $this->access->pagePermissions($actor);
        $this->access->authorize($actor);

        return Inertia::render('Crm/Roles', ['user' => $actor->only(['id', 'name', 'username']),
            'initialFilters' => $filters, 'isCreate' => $record === 'create', ...$navigation]);
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);

        return $this->json($this->roles->read($actor, $this->filters->parse($request->query())));
    }

    public function roles(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);

        return $this->json($this->roles->roles($actor, $this->filters->parseLookup($request->query())));
    }

    public function prepare(Request $request, RoleSaveIntent $intent): JsonResponse
    {
        return $this->json($intent->prepare($this->office->actor($request), $request->json()->all()));
    }

    public function recover(Request $request, RoleSaveResultLookup $lookup): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);
        $result = $lookup->read($actor, $request->query());

        return $this->json($result['body'], $result['status']);
    }

    /** @param array<string,mixed> $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
