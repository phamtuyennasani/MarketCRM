<?php

namespace App\Modules\Notifications\Actions;

use App\Models\AuthDevice;
use App\Models\NotificationDelivery;
use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\PushInstallation;
use App\Models\User;
use App\Modules\Notifications\Events\OfficeNotificationReceived;
use App\Modules\Notifications\NotificationAccess;
use App\Modules\Notifications\NotificationInboxService;
use App\Modules\Notifications\NotificationPreferences;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Support\Clock\Clock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class DispatchNotificationEvent
{
    public function __construct(
        private Clock $clock,
        private SourceRegistry $sources,
        private NotificationAccess $access,
        private NotificationPreferences $preferences,
        private RegisterPushInstallation $registration,
        private NotificationInboxService $inboxService,
    ) {}

    public function dispatch(string $id): bool
    {
        $lease = DB::transaction(function () use ($id): ?string {
            $event = NotificationEvent::query()->whereKey($id)->lockForUpdate()->first();
            $now = $this->clock->now();
            if (! $event || $event->status === 'DISPATCHED' || $event->available_at > $now
                || ($event->status === 'PROCESSING' && $event->lease_until > $now)) {
                return null;
            }
            $token = (string) Str::uuid();
            $event->forceFill(['status' => 'PROCESSING', 'lease_token' => $token, 'lease_until' => $now->modify('+'.config('notifications.lease_seconds').' seconds')])->save();

            return $token;
        }, 3);
        if ($lease === null) {
            return false;
        }

        return DB::transaction(function () use ($id, $lease): bool {
            $event = NotificationEvent::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($event->lease_token !== $lease) {
                return false;
            }
            $resolver = $this->sources->find($event->type);
            if (! $resolver) {
                // A disabled module remains recoverable when its resolver returns.
                $event->forceFill(['status' => 'PENDING', 'lease_token' => null, 'lease_until' => null, 'available_at' => $this->clock->now()->modify('+60 seconds')])->save();

                return false;
            }
            $actionable = $resolver->isActionable($event->source_ref);
            /** @var list<array{inbox_id: string, user_id: string}> $createdInboxes */
            $createdInboxes = [];
            foreach ($event->recipient_ids as $userId) {
                $user = User::query()->find($userId);
                if (! $user || ! $this->access->canView($user, $event->type, $event->source_ref, $event->site_ids)) {
                    continue;
                }
                DB::table('notification_cursors')->insertOrIgnore(['user_id' => $userId, 'last_sequence' => 0]);
                $cursor = DB::table('notification_cursors')->where('user_id', $userId)->lockForUpdate()->first();
                $inbox = NotificationInbox::query()->where('event_id', $event->id)->where('user_id', $userId)->first();
                if (! $inbox) {
                    $sequence = $cursor->last_sequence + 1;
                    $inbox = NotificationInbox::query()->create(['event_id' => $event->id, 'user_id' => $userId, 'recipient_sequence' => $sequence,
                        'category' => $event->category, 'source_ref' => $event->source_ref, 'created_at' => $this->clock->now(), 'resolved_at' => $actionable ? null : $this->clock->now()]);
                    DB::table('notification_cursors')->where('user_id', $userId)->update(['last_sequence' => $sequence]);
                    $createdInboxes[] = ['inbox_id' => $inbox->id, 'user_id' => $user->id];
                }
                // Late recovery still creates inbox history after the push TTL.
                if (! $resolver->isDeliverable($event->source_ref) || $event->expires_at <= $this->clock->now() || ! $this->access->hasActiveSite($user, $event->site_ids) || ! $this->preferences->enabled($user, $event->category)) {
                    continue;
                }
                foreach (PushInstallation::query()->where('user_id', $userId)->whereNull('revoked_at')->whereIn('permission_status', ['authorized', 'provisional'])->get() as $installation) {
                    $device = AuthDevice::query()->find($installation->auth_device_id);
                    try {
                        if (! $device) {
                            continue;
                        }
                        $this->registration->assertDevice($user, $device);
                    } catch (AuthorizationException) {
                        continue;
                    }
                    NotificationDelivery::query()->firstOrCreate(['inbox_id' => $inbox->id, 'installation_id' => $installation->id, 'binding_version' => $installation->binding_version],
                        ['status' => 'PENDING', 'attempts' => 0, 'next_attempt_at' => $this->clock->now()]);
                }
            }
            $event->forceFill(['status' => 'DISPATCHED', 'lease_token' => null, 'lease_until' => null])->save();

            if ($createdInboxes !== [] && (bool) config('notifications.broadcast_realtime', true)) {
                $inboxService = $this->inboxService;
                DB::afterCommit(static function () use ($createdInboxes, $inboxService): void {
                    foreach ($createdInboxes as $item) {
                        try {
                            $user = User::query()->find($item['user_id']);
                            $inbox = NotificationInbox::query()->with('event')->find($item['inbox_id']);
                            if (! $user || ! $inbox) {
                                continue;
                            }
                            $payload = $inboxService->presentForBroadcast($user, $inbox);
                            if ($payload !== null) {
                                event(new OfficeNotificationReceived($user->id, $payload));
                            }
                        } catch (Throwable $error) {
                            Log::warning('notification.broadcast.failed', [
                                'inbox_id' => $item['inbox_id'],
                                'error_code' => class_basename($error),
                            ]);
                        }
                    }
                });
            }

            return true;
        }, 3);
    }
}
