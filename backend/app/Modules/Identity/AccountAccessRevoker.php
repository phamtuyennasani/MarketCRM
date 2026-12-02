<?php

namespace App\Modules\Identity;

use App\Models\AuthDevice;
use App\Models\User;
use App\Modules\Identity\Events\AccountAccessRevoked;
use App\Modules\Identity\Events\DeviceRevoked;
use App\Support\Clock\Clock;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

final class AccountAccessRevoker
{
    public function __construct(private Clock $clock) {}

    public function device(AuthDevice $device): void
    {
        $this->withinTransaction(function () use ($device): void {
            $current = AuthDevice::query()->lockForUpdate()->findOrFail($device->id);
            if ($current->revoked_at !== null && $current->token_id === null) {
                return;
            }
            $tokenId = $current->token_id;
            $current->forceFill(['token_id' => null, 'revoked_at' => $this->clock->now()])->save();
            event(new DeviceRevoked($current));
            if ($tokenId !== null) {
                PersonalAccessToken::query()->whereKey($tokenId)->delete();
            }
        });
    }

    public function account(User $user): void
    {
        $this->withinTransaction(function () use ($user): void {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            foreach ($current->authDevices()->where(fn ($query) => $query->whereNull('revoked_at')->orWhereNotNull('token_id'))->orderBy('id')->get() as $device) {
                $this->device($device);
            }
            $current->tokens()->delete();
            DB::table('sessions')->where('user_id', $current->id)->delete();
            $current->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
            event(new AccountAccessRevoked($current));
        });
    }

    /** @param Closure(): void $callback */
    private function withinTransaction(Closure $callback): void
    {
        if (DB::transactionLevel() > 0) {
            $callback();

            return;
        }

        DB::transaction($callback);
    }
}
