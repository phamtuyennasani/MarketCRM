<?php

declare(strict_types=1);

namespace App\Http\Controllers\Office\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\StaffSitePolicy;
use App\Modules\Identity\Username;
use App\Support\Clock\Clock;
use App\Support\Commands\RequestResultLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    public function __construct(
        private OfficeSiteScope $scope,
        private Access $access,
        private StaffSitePolicy $staffSitePolicy,
        private Clock $clock,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $rawUsername = $request->input('username');
        if (is_string($rawUsername)) {
            $request->merge(['username' => Username::normalize($rawUsername)]);
        }
        $data = $request->validate([
            'username' => ['required', 'string', 'max:64', 'regex:/\A[a-z0-9][a-z0-9._-]*\z/D'],
            'password' => ['required', 'string', 'max:4096'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $user = User::query()->where('username', mb_strtolower($data['username']))->first();
        if (! $user || ! $user->is_active || ! Hash::check($data['password'], $user->password) || $user->hasEnabledTwoFactorAuthentication()) {
            throw ValidationException::withMessages(['username' => 'Tên đăng nhập hoặc mật khẩu không hợp lệ.']);
        }

        Auth::guard('web')->login($user, (bool) ($data['remember'] ?? false));
        $request->session()->regenerate();

        return response()->json($this->sessionPayload($user))
            ->header('Cache-Control', 'private, no-store');
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['logged_out' => true])
            ->header('Cache-Control', 'private, no-store');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $this->scope->actor($request);

        return response()->json($this->sessionPayload($user))
            ->header('Cache-Control', 'private, no-store');
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $user = $this->scope->actor($request);
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:4096'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Mật khẩu hiện tại không đúng.']);
        }

        // Saving a new password triggers AccountAccessRevoker, revoking all other sessions and mobile devices.
        $user->forceFill(['password' => $data['password']])->save();
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json(['password_updated' => true])
            ->header('Cache-Control', 'private, no-store');
    }

    public function requestResult(Request $request, RequestResultLookup $lookup): JsonResponse
    {
        return response()->json($lookup->handleOffice($this->scope->actor($request), $request->query()))
            ->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string, mixed> */
    private function sessionPayload(User $user): array
    {
        $sites = array_values($this->access->sites($user)->map(
            static fn ($site): array => $site->only(['id', 'code', 'name', 'location_note', 'opening_status', 'ready_at', 'is_active'])
        )->all());
        $singleSiteRequired = $this->staffSitePolicy->requiresSingleSiteForUser($user);
        $assignedSiteId = $singleSiteRequired && count($sites) === 1
            ? $sites[0]['id']
            : null;

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'is_active' => (bool) $user->is_active,
                'single_site_required' => $singleSiteRequired,
                'assigned_site_id' => $assignedSiteId,
            ],
            'sites' => $sites,
            'permissions' => $this->access->permissions($user),
            'server_time' => $this->clock->now()->format('Y-m-d\TH:i:s.u\Z'),
        ];
    }
}
