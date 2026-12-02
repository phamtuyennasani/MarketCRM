<?php

namespace App\Http\Middleware;

use App\Models\AuthDevice;
use App\Models\User;
use App\Support\Clock\Clock;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAuthDevice
{
    public function __construct(private Clock $clock) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();
        abort_unless($user instanceof User && $token instanceof PersonalAccessToken, 401);
        $now = $this->clock->now();
        $device = AuthDevice::query()->where('token_id', $token->id)->where('user_id', $user->id)->whereNull('revoked_at')->first();
        abort_unless($device && $token->tokenable_id === $user->id && $token->tokenable_type === $user->getMorphClass(), 401);
        abort_if(($device->expires_at !== null && $device->expires_at <= $now) || ($token->expires_at !== null && $token->expires_at <= $now), 401);
        if ($request->hasHeader('X-Device-ID')) {
            abort_unless(hash_equals($device->id, $request->header('X-Device-ID')), 401);
        }
        $device->forceFill(['last_seen_at' => $now])->save();
        $request->attributes->set('auth_device', $device);

        return $next($request);
    }
}
