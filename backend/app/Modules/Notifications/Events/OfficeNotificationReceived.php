<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Real-time CRM Web notification broadcast over Laravel Reverb.
 * Delivered strictly to the authenticated recipient's private channel
 * with already-sanitized, current-ACL-verified inbox metadata.
 */
final class OfficeNotificationReceived implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $userId,
        public readonly array $payload,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('office.user.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'office.notification.received';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
