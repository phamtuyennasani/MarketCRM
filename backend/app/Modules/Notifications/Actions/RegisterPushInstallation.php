<?php

namespace App\Modules\Notifications\Actions;

use App\Models\AuthDevice;
use App\Models\PushInstallation;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class RegisterPushInstallation
{
    public function __construct(private Clock $clock) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{installation_id: string, binding_version: int, binding_secret: string}
     */
    public function register(User $user, AuthDevice $device, string $id, array $input): array
    {
        Validator::make(['id' => $id, ...$input], [
            'id' => ['required', 'uuid'], 'platform' => ['required', Rule::in(['android', 'ios', 'ipados'])],
            'fid' => ['required', 'string', 'max:2048', 'regex:/\A[!-~]+\z/D'],
            'permission_status' => ['required', Rule::in(['authorized', 'provisional', 'denied', 'not_determined'])],
            'binding_secret' => ['sometimes', 'string', 'max:128'],
        ])->validate();
        try {
            return DB::transaction(function () use ($user, $device, $id, $input): array {
                $this->assertDevice($user, $device, lock: true);
                $installation = PushInstallation::query()->whereKey($id)->lockForUpdate()->first();
                if ($installation) {
                    $sameOwner = $installation->user_id === $user->id && $installation->auth_device_id === $device->id;
                    if (! $sameOwner && ($installation->revoked_at === null || ! hash_equals($installation->ownership_secret_hash, hash('sha256', $input['binding_secret'] ?? '')))) {
                        throw new AuthorizationException('Bản cài thuộc một phiên thiết bị khác.');
                    }
                    if (! $sameOwner || $installation->fid_hash !== hash('sha256', $input['fid']) || $installation->revoked_at !== null) {
                        $installation->binding_version++;
                        RevokePushInstallation::cancelDeliveries($installation->id, $this->clock);
                    }
                } else {
                    $installation = new PushInstallation(['id' => $id, 'binding_version' => 1]);
                }
                // Recoverable after a lost PUT response; rotates on account/device change.
                // An authenticated owner can obtain its own secret, never another owner's.
                $secret = hash_hmac('sha256', 'push-owner:'.$id.':'.$user->id.':'.$device->id, (string) config('app.key'));
                $installation->fill([
                    'user_id' => $user->id, 'auth_device_id' => $device->id, 'platform' => $input['platform'],
                    'project' => config('notifications.project'), 'environment' => config('notifications.environment'),
                    'fid' => $input['fid'], 'fid_hash' => hash('sha256', $input['fid']),
                    'permission_status' => $input['permission_status'], 'last_seen_at' => $this->clock->now(), 'revoked_at' => null,
                    'ownership_secret_hash' => hash('sha256', $secret),
                ])->save();

                return ['installation_id' => $installation->id, 'binding_version' => $installation->binding_version, 'binding_secret' => $secret];
            }, 3);
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw ValidationException::withMessages(['fid' => ['Địa chỉ nhận push đã được gắn với bản cài khác.']]);
            }
            throw $exception;
        }
    }

    public function assertDevice(User $user, AuthDevice $device, bool $lock = false): void
    {
        $fresh = AuthDevice::query()->whereKey($device->id)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if (! $fresh || $fresh->user_id !== $user->id || ! User::query()->whereKey($user->id)->where('is_active', true)->exists()
            || $fresh->revoked_at !== null || $fresh->expires_at === null || $fresh->expires_at <= $this->clock->now() || $fresh->token_id === null
            || ! $fresh->token()->where('tokenable_id', $user->id)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $this->clock->now()->format('Y-m-d H:i:s.u')))->exists()) {
            throw new AuthorizationException('Phiên thiết bị không còn hiệu lực.');
        }
    }
}
