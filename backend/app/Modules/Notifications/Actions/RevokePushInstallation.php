<?php

namespace App\Modules\Notifications\Actions;

use App\Models\AuthDevice;
use App\Models\NotificationDelivery;
use App\Models\PushInstallation;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class RevokePushInstallation
{
    public function __construct(private Clock $clock, private RegisterPushInstallation $registration) {}

    public function revoke(User $user, AuthDevice $device, string $id): void
    {
        DB::transaction(function () use ($user, $device, $id): void {
            $this->registration->assertDevice($user, $device, lock: true);
            $installation = PushInstallation::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($installation->user_id !== $user->id || $installation->auth_device_id !== $device->id) {
                throw new AuthorizationException('Bản cài thuộc một phiên thiết bị khác.');
            }
            if ($installation->revoked_at === null) {
                $installation->forceFill(['revoked_at' => $this->clock->now(), 'binding_version' => $installation->binding_version + 1])->save();
            }
            self::cancelDeliveries($id, $this->clock);
        }, 3);
    }

    public static function cancelDeliveries(string $installationId, Clock $clock): void
    {
        NotificationDelivery::query()->where('installation_id', $installationId)->whereIn('status', ['PENDING', 'RETRY', 'SENDING', 'CONFIGURATION_ERROR'])
            ->update(['status' => 'CANCELLED', 'error_code' => 'BINDING_REVOKED', 'lease_token' => null, 'lease_until' => null, 'updated_at' => $clock->now()->format('Y-m-d H:i:s.u')]);
    }
}
