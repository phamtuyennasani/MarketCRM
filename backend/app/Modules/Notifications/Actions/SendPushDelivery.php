<?php

namespace App\Modules\Notifications\Actions;

use App\Models\AuthDevice;
use App\Models\NotificationDelivery;
use App\Models\NotificationInbox;
use App\Models\PushInstallation;
use App\Models\User;
use App\Modules\Notifications\Gateways\PushAddress;
use App\Modules\Notifications\Gateways\PushFailure;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Notifications\NotificationAccess;
use App\Modules\Notifications\NotificationPreferences;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Support\Clock\Clock;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;

final class SendPushDelivery
{
    public function __construct(private Clock $clock, private PushGateway $gateway, private SourceRegistry $sources, private NotificationAccess $access, private NotificationPreferences $preferences, private RegisterPushInstallation $registration) {}

    public function send(string $id): bool
    {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('Push provider calls must run outside database transactions.');
        }
        $claim = DB::transaction(function () use ($id): ?array {
            $delivery = NotificationDelivery::query()->whereKey($id)->lockForUpdate()->first();
            $now = $this->clock->now();
            if (! $delivery || ! in_array($delivery->status, ['PENDING', 'RETRY', 'SENDING'], true)
                || $delivery->next_attempt_at > $now || ($delivery->status === 'SENDING' && $delivery->lease_until > $now)) {
                return null;
            }
            $inbox = NotificationInbox::query()->with('event')->findOrFail($delivery->inbox_id);
            $installation = PushInstallation::query()->findOrFail($delivery->installation_id);
            $reason = $this->ineligible($delivery, $installation, $inbox);
            if ($reason !== null || $delivery->attempts >= config('notifications.max_attempts')) {
                $delivery->forceFill(['status' => $reason === 'EXPIRED' ? 'EXPIRED' : 'CANCELLED', 'error_code' => $reason ?? 'MAX_ATTEMPTS', 'lease_token' => null, 'lease_until' => null])->save();

                return null;
            }
            $lease = (string) Str::uuid();
            $delivery->forceFill(['status' => 'SENDING', 'attempts' => $delivery->attempts + 1, 'lease_token' => $lease,
                'lease_until' => $now->modify('+'.config('notifications.lease_seconds').' seconds')])->save();

            return [$lease, $installation, $inbox];
        }, 3);
        if ($claim === null) {
            return false;
        }
        [$lease, $installation, $inbox] = $claim;
        // Re-read after committing the claim and immediately before provider I/O.
        $delivery = NotificationDelivery::query()->findOrFail($id);
        $installation->refresh();
        $reason = $this->ineligible($delivery, $installation, $inbox);
        if ($delivery->lease_token !== $lease || $reason !== null) {
            $this->complete($id, $lease, ['status' => $reason === 'EXPIRED' ? 'EXPIRED' : 'CANCELLED', 'error_code' => $reason ?? 'LEASE_LOST']);

            return false;
        }
        $payload = ['notification' => ['title' => 'MarketCRM', 'body' => 'Bạn có thông báo mới'],
            'data' => ['notification_id' => $inbox->id, 'link_token' => hash_hmac('sha256', 'notification:'.$inbox->user_id.':'.$inbox->id, (string) config('app.key'))]];
        $ttl = max(0, $inbox->event->expires_at->getTimestamp() - $this->clock->now()->getTimestamp());
        try {
            $messageId = $this->gateway->send(new PushAddress($installation->fid, $installation->project, $installation->environment), $payload, $ttl);
            // Provider acceptance never marks a notification as read.
            $this->complete($id, $lease, ['status' => 'PROVIDER_ACCEPTED', 'provider_message_id' => $messageId, 'error_code' => null]);
        } catch (PushFailure $failure) {
            $this->failure($delivery, $lease, $installation, $inbox, $failure);
        }
        // Unexpected crashes intentionally leave a lease for scheduler recovery.

        return true;
    }

    private function ineligible(NotificationDelivery $delivery, PushInstallation $installation, NotificationInbox $inbox): ?string
    {
        if ($inbox->event->expires_at <= $this->clock->now()) {
            return 'EXPIRED';
        }
        if ($installation->revoked_at !== null || $installation->binding_version !== $delivery->binding_version || $installation->user_id !== $inbox->user_id
            || ! in_array($installation->permission_status, ['authorized', 'provisional'], true)
            || $installation->project !== config('notifications.project') || $installation->environment !== config('notifications.environment')) {
            return 'BINDING_CHANGED';
        }
        $user = User::query()->find($inbox->user_id);
        $device = AuthDevice::query()->find($installation->auth_device_id);
        if (! $user || ! $device) {
            return 'SESSION_REVOKED';
        }
        try {
            $this->registration->assertDevice($user, $device);
        } catch (AuthorizationException) {
            return 'SESSION_REVOKED';
        }
        if (! $this->access->inbox($user, $inbox)) {
            return 'ACCESS_REVOKED';
        }
        if (! $this->access->hasActiveSite($user, $inbox->event->site_ids)) {
            return 'SITE_INACTIVE';
        }
        if (! $this->preferences->enabled($user, $inbox->category)) {
            return 'PREFERENCE_DISABLED';
        }
        if (! $this->sources->require($inbox->event->type)->isDeliverable($inbox->source_ref)) {
            return 'SOURCE_RESOLVED';
        }

        return null;
    }

    private function failure(NotificationDelivery $delivery, string $lease, PushInstallation $installation, NotificationInbox $inbox, PushFailure $failure): void
    {
        if ($failure->errorCode === 'UNREGISTERED' || ($failure->errorCode === 'INVALID_ARGUMENT' && $failure->invalidAddress)) {
            DB::transaction(function () use ($delivery, $lease, $installation, $failure): void {
                $current = PushInstallation::query()->whereKey($installation->id)->lockForUpdate()->firstOrFail();
                $currentDelivery = NotificationDelivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
                if ($currentDelivery->status !== 'SENDING' || $currentDelivery->lease_token !== $lease) {
                    return;
                }
                if ($current->binding_version === $delivery->binding_version) {
                    $current->forceFill(['revoked_at' => $this->clock->now(), 'binding_version' => $current->binding_version + 1])->save();
                    $this->complete($delivery->id, $lease, ['status' => 'FAILED', 'error_code' => $failure->errorCode]);
                    RevokePushInstallation::cancelDeliveries($current->id, $this->clock);
                }
            }, 3);

            return;
        }
        if ($failure->errorCode === 'CONFIGURATION_ERROR' || in_array($failure->httpStatus, [401, 403], true)) {
            Log::critical('notification.push.configuration_error', ['delivery_id' => $delivery->id, 'error_code' => $failure->errorCode]);
            $this->complete($delivery->id, $lease, ['status' => 'CONFIGURATION_ERROR', 'error_code' => $failure->errorCode]);

            return;
        }
        $transient = $failure->errorCode === 'TIMEOUT' || $failure->httpStatus === 429 || $failure->httpStatus >= 500;
        if ($transient && $delivery->attempts < config('notifications.max_attempts')) {
            $delay = max($failure->retryAfter ?? 0, min(3600, 2 ** min($delivery->attempts, 11)) + random_int(0, 5));
            $next = $this->clock->now()->modify('+'.$delay.' seconds');
            if ($next < $inbox->event->expires_at) {
                $this->complete($delivery->id, $lease, ['status' => 'RETRY', 'error_code' => $failure->errorCode, 'next_attempt_at' => $next]);

                return;
            }
        }
        $this->complete($delivery->id, $lease, ['status' => $inbox->event->expires_at <= $this->clock->now() ? 'EXPIRED' : 'FAILED', 'error_code' => $failure->errorCode]);
    }

    /** @param array<string, mixed> $attributes */
    private function complete(string $id, string $lease, array $attributes): void
    {
        foreach ($attributes as $key => $value) {
            if ($value instanceof DateTimeInterface) {
                $attributes[$key] = $value->format('Y-m-d H:i:s.u');
            }
        }
        NotificationDelivery::query()->whereKey($id)->where('lease_token', $lease)->where('status', 'SENDING')
            ->update([...$attributes, 'lease_token' => null, 'lease_until' => null, 'updated_at' => $this->clock->now()->format('Y-m-d H:i:s.u')]);
    }
}
