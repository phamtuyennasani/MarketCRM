<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Models\AuthDevice;
use App\Models\User;
use App\Modules\Notifications\Actions\RegisterPushInstallation;
use App\Modules\Notifications\Actions\RevokePushInstallation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

final class InstallationController
{
    public function update(Request $request, string $installationId, RegisterPushInstallation $register): JsonResponse
    {
        return response()->json($register->register($request->user(), $this->device($request), $installationId, $request->only(['fid', 'platform', 'permission_status', 'binding_secret'])));
    }

    public function destroy(Request $request, string $installationId, RevokePushInstallation $revoke): JsonResponse
    {
        $revoke->revoke($request->user(), $this->device($request), $installationId);

        return response()->json(['revoked' => true]);
    }

    private function device(Request $request): AuthDevice
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();
        if (! $user instanceof User || ! $token instanceof PersonalAccessToken) {
            throw new AuthorizationException('Cần phiên thiết bị hợp lệ.');
        }

        return AuthDevice::query()->where('user_id', $user->id)->where('token_id', $token->id)->firstOrFail();
    }
}
