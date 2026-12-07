<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\UserManagementAccess;
use App\Support\Crm\UserManagementFilters;
use App\Support\Crm\UserManagementReadModel;
use App\Support\Crm\UserSaveIntent;
use App\Support\Crm\UserSaveResultLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class UserManagementController extends Controller
{
    public function __construct(private OfficeSiteScope $office, private UserManagementAccess $access,
        private UserManagementFilters $filters, private UserManagementReadModel $users) {}

    public function show(Request $request): Response
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);
        $input = $request->query();
        $record = $request->route('record');
        if (is_string($record)) {
            $input['user_id'] = $record === 'create' ? null : $record;
        }
        $filters = $this->filters->parse($input);
        $navigation = $this->access->pagePermissions($actor);
        $this->access->authorize($actor);

        return Inertia::render('Crm/Users', ['user' => $actor->only(['id', 'name', 'username']),
            'initialFilters' => $filters, 'createUnavailable' => $record === 'create', ...$navigation]);
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);

        return $this->json($this->users->read($actor, $this->filters->parse($request->query())));
    }

    public function users(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);

        return $this->json($this->users->users($actor, $this->filters->parseLookup($request->query())));
    }

    public function sites(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);

        return $this->json($this->users->sites($actor, $this->filters->parseLookup($request->query(), true)));
    }

    public function roles(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);

        return $this->json($this->users->roles($actor, $this->filters->parseLookup($request->query(), true)));
    }

    public function policy(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);

        return $this->json($this->users->policy($actor, $request->json()->all()));
    }

    public function prepare(Request $request, UserSaveIntent $intent): JsonResponse
    {
        return $this->json($intent->prepare($this->office->actor($request), (string) $request->route('record'),
            $request->json()->all(), $request->headers->get('X-User-Intent-Proof')));
    }

    public function recover(Request $request, UserSaveResultLookup $lookup): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);
        $result = $lookup->read($actor, $request->json()->all());

        return $this->json($result['body'], $result['status']);
    }

    /** @param array<string,mixed> $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
