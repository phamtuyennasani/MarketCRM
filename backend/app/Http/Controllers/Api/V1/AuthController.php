<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuthDevice;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\AccountAccessRevoker;
use App\Support\Clock\Clock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    public function login(Request $request, Clock $clock, Access $access): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:4096'],
            'device_name' => ['required', 'string', 'max:120'],
            'platform' => ['required', Rule::in(['android', 'ios', 'ipados'])],
        ]);

        return DB::transaction(function () use ($data, $clock, $access): JsonResponse {
            // Account lock serializes token issuance against disable/password changes.
            $user = User::query()->where('email', mb_strtolower($data['email']))->lockForUpdate()->first();
            if (! $user || ! $user->is_active || ! Hash::check($data['password'], $user->password) || $user->hasEnabledTwoFactorAuthentication()) {
                throw ValidationException::withMessages(['email' => 'Thông tin đăng nhập không hợp lệ.']);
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

            return response()->json([
                'token_type' => 'Bearer',
                'access_token' => $token->plainTextToken,
                'device' => $this->deviceData($device),
                'user' => $this->userData($user),
                'sites' => $this->siteData($user, $access),
                'permissions' => $access->permissions($user),
            ], 201);
        });
    }

    public function logout(Request $request, AccountAccessRevoker $revoker): JsonResponse
    {
        $revoker->device($request->attributes->get('auth_device'));

        return response()->json(['logged_out' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->userData($request->user())]);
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

    /** @return array{id: string, name: string, email: string, is_active: bool} */
    private function userData(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'is_active' => (bool) $user->is_active];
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
