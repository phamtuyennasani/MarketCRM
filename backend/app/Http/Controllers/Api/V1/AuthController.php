<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuthDevice;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\AccountAccessRevoker;
use App\Modules\Identity\OfflineReadGrant;
use App\Modules\Identity\StaffSitePolicy;
use App\Modules\Identity\Username;
use App\Support\Clock\Clock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    public function login(Request $request, Clock $clock, Access $access, OfflineReadGrant $offline, StaffSitePolicy $staffSitePolicy): JsonResponse
    {
        $username = $request->input('username');
        if (is_string($username)) {
            $request->merge(['username' => Username::normalize($username)]);
        }
        $data = $request->validate([
            'username' => ['required_without:email', Rule::prohibitedIf($request->filled('email')), 'string', 'max:64', 'regex:/\A[a-z0-9][a-z0-9._-]*\z/D'],
            'email' => ['required_without:username', Rule::prohibitedIf($request->filled('username')), 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:4096'],
            'device_name' => ['required', 'string', 'max:120'],
            'platform' => ['required', Rule::in(['android', 'ios', 'ipados'])],
        ]);

        return DB::transaction(function () use ($data, $clock, $access, $offline, $staffSitePolicy): JsonResponse {
            // Account lock serializes token issuance against disable/password changes.
            $field = isset($data['username']) ? 'username' : 'email';
            $user = User::query()->where($field, mb_strtolower($data[$field]))->lockForUpdate()->first();
            if (! $user || ! $user->is_active || ! Hash::check($data['password'], $user->password) || $user->hasEnabledTwoFactorAuthentication()) {
                throw ValidationException::withMessages([$field => 'Thông tin đăng nhập không hợp lệ.']);
            }
            $expiresAt = $clock->now()->modify('+'.(int) config('crm.auth_token_ttl_days', 30).' days');
            $token = $user->createToken($data['device_name'], ['*'], $expiresAt);
            $device = $user->authDevices()->create([
                'token_id' => $token->accessToken->id,
                'name' => $data['device_name'],
                'platform' => $data['platform'],
                'last_seen_at' => $clock->now(),
                'expires_at' => $expiresAt,
            ]);
            // PAT expiry has second precision; cap against persisted values.
            $device->refresh();
            $token->accessToken->refresh();
            $sites = $this->siteData($user, $access);

            return response()->json([
                'token_type' => 'Bearer',
                'access_token' => $token->plainTextToken,
                'device' => $this->deviceData($device),
                'user' => $this->userData($user, $sites, $staffSitePolicy),
                'sites' => $sites,
                'permissions' => $access->permissions($user),
                ...$offline->issue($device->expires_at, $token->accessToken->expires_at),
            ], 201)->header('Cache-Control', 'private, no-store');
        });
    }

    public function logout(Request $request, AccountAccessRevoker $revoker): JsonResponse
    {
        $revoker->device($request->attributes->get('auth_device'));

        return response()->json(['logged_out' => true]);
    }

    public function me(Request $request, Access $access, OfflineReadGrant $offline, StaffSitePolicy $staffSitePolicy): JsonResponse
    {
        $device = $request->attributes->get('auth_device');
        $token = $request->user()->currentAccessToken();
        // auth.device has already rejected cookie/transient authentication.
        abort_unless($device instanceof AuthDevice, 401);
        $sites = $this->siteData($request->user(), $access);

        return response()->json(['data' => $this->userData($request->user(), $sites, $staffSitePolicy),
            'device' => $this->deviceData($device),
            'sites' => $sites,
            'permissions' => $access->permissions($request->user()),
            ...$offline->issue($device->expires_at, $token->expires_at),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function sites(Request $request, Access $access): JsonResponse
    {
        return response()->json(['data' => $this->siteData($request->user(), $access)]);
    }

    public function permissions(Request $request, Access $access): JsonResponse
    {
        return response()->json(['data' => $access->permissions($request->user())]);
    }

    public function revokeDevice(Request $request, string $device, AccountAccessRevoker $revoker): JsonResponse
    {
        $owned = $request->user()->authDevices()->findOrFail($device);
        $revoker->device($owned);

        return response()->json(['revoked' => true]);
    }

    /**
     * @param  list<array<string, mixed>>  $sites
     * @return array{id: string, name: string, username: string, email: string, is_active: bool, single_site_required: bool, assigned_site_id: string|null}
     */
    private function userData(User $user, array $sites, StaffSitePolicy $staffSitePolicy): array
    {
        $singleSiteRequired = $staffSitePolicy->requiresSingleSiteForUser($user);
        $assignedSiteId = $singleSiteRequired && count($sites) === 1 && is_string($sites[0]['id'] ?? null)
            ? $sites[0]['id']
            : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'single_site_required' => $singleSiteRequired,
            'assigned_site_id' => $assignedSiteId,
        ];
    }

    /** @return array{id: string, name: string, platform: string, expires_at: string|null} */
    private function deviceData(AuthDevice $device): array
    {
        return ['id' => $device->id, 'name' => $device->name, 'platform' => $device->platform, 'expires_at' => $device->expires_at?->toISOString()];
    }

    /** @return list<array<string, mixed>> */
    private function siteData(User $user, Access $access): array
    {
        return array_values($access->sites($user)->map(fn ($site) => $site->only(['id', 'code', 'name', 'location_note', 'opening_status', 'ready_at']))->all());
    }
}
