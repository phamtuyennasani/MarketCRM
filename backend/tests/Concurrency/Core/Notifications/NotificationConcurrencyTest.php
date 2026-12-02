<?php

namespace Tests\Concurrency\Core\Notifications;

use App\Models\NotificationDelivery;
use App\Models\NotificationInbox;
use Illuminate\Support\Facades\DB;
use Tests\Support\Notifications\NotificationProcessHarness;
use Tests\Support\Notifications\NotificationTestCase;

class NotificationConcurrencyTest extends NotificationTestCase
{
    public function test_two_real_workers_contend_on_event_lease_and_create_one_inbox_delivery_sequence(): void
    {
        $this->install();
        $event = $this->record();
        $workers = (new NotificationProcessHarness)->run('dispatch_race', ['event_id' => $event->id]);
        $this->assertWorkers($workers);
        $this->assertContains('database_contention_observed', array_column($workers['a']['events'], 'event'));
        $this->assertTrue($workers['a']['result']['processed']);
        $this->assertFalse($workers['b']['result']['processed']);
        $this->assertSame(1, NotificationInbox::query()->where('event_id', $event->id)->count());
        $this->assertSame(1, NotificationDelivery::query()->count());
        $this->assertSame(1, (int) DB::table('notification_cursors')->where('user_id', $this->actor->id)->value('last_sequence'));
    }

    public function test_two_real_workers_contend_on_delivery_lease_but_call_provider_once(): void
    {
        $this->install();
        $this->dispatch();
        $delivery = NotificationDelivery::query()->firstOrFail();
        $workers = (new NotificationProcessHarness)->run('send_race', ['delivery_id' => $delivery->id]);
        $this->assertWorkers($workers);
        $this->assertContains('database_contention_observed', array_column($workers['a']['events'], 'event'));
        $calls = array_filter(array_merge($workers['a']['events'], $workers['b']['events']), fn ($event) => $event['event'] === 'provider_called');
        $this->assertCount(1, $calls);
        $this->assertSame('PROVIDER_ACCEPTED', $delivery->fresh()->status);
        $this->assertSame(1, $delivery->fresh()->attempts);
        $this->assertNull(NotificationInbox::query()->firstOrFail()->read_at);
    }

    public function test_process_dies_after_committed_event_lease_and_another_recovers_after_expiry(): void
    {
        $this->install();
        $event = $this->record();
        $workers = (new NotificationProcessHarness)->run('lease_crash', ['event_id' => $event->id], ['a' => 75]);
        $this->assertSame(75, $workers['a']['exit_code']);
        $this->assertNull($workers['a']['result']);
        $this->assertContains('crashed_after_committed_lease', array_column($workers['a']['events'], 'event'));
        $this->assertTrue($workers['b']['result']['processed']);
        $this->assertSame('DISPATCHED', $event->fresh()->status);
        $this->assertSame(1, NotificationInbox::query()->where('event_id', $event->id)->count());
        $this->assertSame(1, NotificationDelivery::query()->count());
    }

    private function assertWorkers(array $workers): void
    {
        foreach ($workers as $worker) {
            $this->assertSame(0, $worker['exit_code']);
            $this->assertContains('worker_booted', array_column($worker['events'], 'event'));
            $this->assertSame(config('crm.schema_profile'), $worker['events'][0]['profile']);
            $this->assertSame(0, $worker['result']['transaction_level']);
        }
    }
}
