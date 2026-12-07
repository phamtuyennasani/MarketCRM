<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\SiteManagementAccess;
use App\Support\Crm\SiteManagementFilters;
use App\Support\Crm\SiteManagementReadModel;
use App\Support\Crm\SiteSaveIntent;
use App\Support\Crm\SiteSaveResultLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class SiteManagementController extends Controller
{
    public function __construct(private OfficeSiteScope $office, private SiteManagementAccess $access,
        private SiteManagementFilters $filters, private SiteManagementReadModel $sites) {}

    public function show(Request $request): Response
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);
        $record = $request->route('record');
        $filters = $this->filters->parse($request->query(), is_string($record) ? $record : null);
        $permissions = $this->access->pagePermissions($actor);
        $this->access->authorize($actor);

        return Inertia::render('Crm/Sites', ['user' => $actor->only(['id', 'name', 'username']),
            'initialFilters' => $filters, ...$permissions]);
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);

        return response()->json($this->sites->read($actor, $this->filters->parse($request->query())))
            ->header('Cache-Control', 'private, no-store');
    }

    public function prepare(Request $request, SiteSaveIntent $intent): JsonResponse
    {
        return response()->json($intent->prepare($this->office->actor($request), $request->json()->all()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function recover(Request $request, SiteSaveResultLookup $lookup): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);
        $result = $lookup->read($actor, $request->query());

        return response()->json($result['body'], $result['status'])->header('Cache-Control', 'private, no-store');
    }
}
