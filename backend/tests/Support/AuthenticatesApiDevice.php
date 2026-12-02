<?php

namespace Tests\Support;

use App\Models\AuthDevice;
use App\Models\User;
use App\Support\Clock\Clock;

trait AuthenticatesApiDevice
{
    protected function authenticateApiDevice(User $user): AuthDevice
    {
        $expires = app(Clock::class)->now()->modify('+30 days');
        $token = $user->createToken('Test device', ['*'], $expires);
        $device = $user->authDevices()->create([
            'token_id' => $token->accessToken->id,
            'name' => 'Test device',
            'platform' => 'android',
            'expires_at' => $expires,
        ]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token->plainTextToken);

        return $device;
    }
}
