<?php

namespace App\Modules\Notifications\Listeners;

use App\Models\PushInstallation;
use App\Modules\Identity\Events\AccountAccessRevoked;
use App\Modules\Identity\Events\DeviceRevoked;
use App\Modules\Notifications\Actions\RevokePushInstallation;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\DB;
use LogicException;

final class RevokeNotificationInstallations
{
    public function __construct(private Clock $clock) {}

    public function device(DeviceRevoked $event): void
    {
        $this->revoke(['auth_device_id' => $event->device->id]);
    }

    public function account(AccountAccessRevoked $event): void
    {
        $this->revoke(['user_id' => $event->user->id]);
    }

    /** @param array<string, string> $where */
    private function revoke(array $where): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Push revocation must share the identity transaction.');
        }
        foreach (PushInstallation::query()->where($where)->whereNull('revoked_at')->orderBy('id')->lockForUpdate()->get() as $installation) {
            $installation->forceFill(['revoked_at' => $this->clock->now(), 'binding_version' => $installation->binding_version + 1])->save();
            RevokePushInstallation::cancelDeliveries($installation->id, $this->clock);
        }
    }
}
