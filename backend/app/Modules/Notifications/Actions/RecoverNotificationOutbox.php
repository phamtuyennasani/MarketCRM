<?php

namespace App\Modules\Notifications\Actions;

use App\Models\NotificationDelivery;
use App\Models\NotificationEvent;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RecoverNotificationOutbox
{
    public function __construct(private Clock $clock, private DispatchNotificationEvent $dispatch, private SendPushDelivery $send) {}

    /** @return array{events: int, deliveries: int, errors: int} */
    public function run(int $limit = 100): array
    {
        $counts = ['events' => 0, 'deliveries' => 0, 'errors' => 0];
        $limit = max(1, min(1000, $limit));
        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        foreach (NotificationEvent::query()->where('available_at', '<=', $now)->where(fn ($q) => $q->where('status', 'PENDING')->orWhere(fn ($q) => $q->where('status', 'PROCESSING')->where('lease_until', '<=', $now)))->orderBy('created_at')->limit($limit)->pluck('id') as $id) {
            try {
                $counts['events'] += (int) $this->dispatch->dispatch($id);
            } catch (Throwable $exception) {
                $counts['errors']++;
                Log::error('notification.outbox.event_failed', ['event_id' => $id, 'error_code' => class_basename($exception)]);
            }
        }
        foreach (NotificationDelivery::query()->where('next_attempt_at', '<=', $now)->where(fn ($q) => $q->whereIn('status', ['PENDING', 'RETRY'])->orWhere(fn ($q) => $q->where('status', 'SENDING')->where('lease_until', '<=', $now)))->orderBy('created_at')->limit($limit)->pluck('id') as $id) {
            try {
                $counts['deliveries'] += (int) $this->send->send($id);
            } catch (Throwable $exception) {
                $counts['errors']++;
                Log::error('notification.outbox.delivery_failed', ['delivery_id' => $id, 'error_code' => class_basename($exception)]);
            }
        }

        return $counts;
    }

    /** Explicit operator action after correcting provider credentials. */
    public function retryConfigurationFailures(): int
    {
        return NotificationDelivery::query()->where('status', 'CONFIGURATION_ERROR')->update(['status' => 'RETRY', 'next_attempt_at' => $this->clock->now()->format('Y-m-d H:i:s.u'), 'error_code' => null]);
    }
}
