<?php

declare(strict_types=1);

namespace App\Http\Controllers\Office\V1;

use App\Http\Controllers\Controller;
use App\Modules\Identity\IdentityAdministration;
use App\Modules\Identity\Queries\IdentityQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IdentityController extends Controller
{
    public function __construct(
        private OfficeSiteScope $scope,
        private IdentityQuery $query,
        private IdentityAdministration $admin,
    ) {}

    public function sites(Request $request): JsonResponse
    {
        $page = PageParameters::fromRequest($request);
        $result = $this->query->sites($this->scope->actor($request), $request->query(), $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $result['filters']);
    }

    public function site(Request $request, string $site): JsonResponse
    {
        return response()->json(['data' => $this->query->site($this->scope->actor($request), $site)]);
    }

    public function storeSite(Request $request): JsonResponse
    {
        return $this->saveSite($request);
    }

    public function updateSite(Request $request, string $site): JsonResponse
    {
        return $this->saveSite($request, $site);
    }

    public function users(Request $request): JsonResponse
    {
        $page = PageParameters::fromRequest($request);
        $result = $this->query->users($this->scope->actor($request), $request->query(), $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $result['filters']);
    }

    public function user(Request $request, string $user): JsonResponse
    {
        return response()->json(['data' => $this->query->user($this->scope->actor($request), $user)]);
    }

    public function storeUser(Request $request): JsonResponse
    {
        return $this->saveUser($request);
    }

    public function updateUser(Request $request, string $user): JsonResponse
    {
        return $this->saveUser($request, $user);
    }

    public function roles(Request $request): JsonResponse
    {
        $page = PageParameters::fromRequest($request);
        $result = $this->query->roles($this->scope->actor($request), $request->query(), $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $result['filters']);
    }

    public function role(Request $request, string $role): JsonResponse
    {
        return response()->json(['data' => $this->query->role($this->scope->actor($request), $role)]);
    }

    public function storeRole(Request $request): JsonResponse
    {
        return $this->saveRole($request);
    }

    public function updateRole(Request $request, string $role): JsonResponse
    {
        return $this->saveRole($request, $role);
    }

    public function permissions(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->query->permissions($this->scope->actor($request))]);
    }

    private function saveSite(Request $request, ?string $id = null): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $this->admin->saveSite($actor, $key, $this->scope->body($request), $id);

        return ApiResponse::command(new CommandContext($actor->id, 'identity.site.save', $key), $result);
    }

    private function saveUser(Request $request, ?string $id = null): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $this->admin->saveUser($actor, $key, $this->scope->body($request), $id);

        return ApiResponse::command(new CommandContext($actor->id, 'identity.user.save', $key), $result);
    }

    private function saveRole(Request $request, ?string $id = null): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $this->admin->saveRole($actor, $key, $this->scope->body($request), $id);

        return ApiResponse::command(new CommandContext($actor->id, 'identity.role.save', $key), $result);
    }
}
