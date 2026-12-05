<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Models\NotificationDelivery;
use App\Models\NotificationInbox;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ProcessNotificationEventJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly string $eventId)
    {
        $this->afterCommit();
    }

    public function handle(DispatchNotificationEvent $dispatch): void
    {
        $dispatch->dispatch($this->eventId);
        $inboxIds = NotificationInbox::query()->where('event_id', $this->eventId)->pluck('id');
        if ($inboxIds->isEmpty()) {
            return;
        }
        $deliveryIds = NotificationDelivery::query()
            ->whereIn('inbox_id', $inboxIds)
            ->whereIn('status', ['PENDING', 'RETRY'])
            ->pluck('id');
        foreach ($deliveryIds as $deliveryId) {
            SendPushDeliveryJob::dispatch((string) $deliveryId);
        }
    }
}
