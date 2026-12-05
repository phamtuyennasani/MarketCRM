<?php

declare(strict_types=1);

namespace Tests\Unit\Notifications;

use App\Modules\Notifications\Jobs\ProcessNotificationEventJob;
use App\Modules\Notifications\Jobs\SendPushDeliveryJob;
use PHPUnit\Framework\TestCase;

final class NotificationJobsTest extends TestCase
{
    public function test_notification_jobs_survive_queue_serialization_with_after_commit_enabled(): void
    {
        $event = unserialize(serialize(new ProcessNotificationEventJob('event-id')));
        $this->assertInstanceOf(ProcessNotificationEventJob::class, $event);
        $this->assertSame('event-id', $event->eventId);
        $this->assertTrue($event->afterCommit);

        $delivery = unserialize(serialize(new SendPushDeliveryJob('delivery-id')));
        $this->assertInstanceOf(SendPushDeliveryJob::class, $delivery);
        $this->assertSame('delivery-id', $delivery->deliveryId);
        $this->assertTrue($delivery->afterCommit);
    }
}
