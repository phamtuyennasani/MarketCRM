<?php

namespace Tests\Feature\Core\CostReminders;

use App\Models\NotificationDelivery;
use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\Site;
use App\Modules\Inventory\Notifications\CostReminderSourceResolver;
use App\Modules\Inventory\Notifications\LotCostReminders;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Actions\SendPushDelivery;
use App\Modules\Notifications\Jobs\RemindOverdueLotCosts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;

class SchedulerTest extends CostReminderTestCase
{
    public function test_real_console_schedule_and_queue_job_use_the_same_durable_daily_generator(): void
    {
        $this->openingLots();
        $this->afterDue();
        $this->artisan('crm:remind-overdue-lot-costs')->assertSuccessful();
        $event = $this->reminderFor();
        app()->call([new RemindOverdueLotCosts, 'handle']);
        $this->artisan('crm:remind-overdue-lot-costs')->assertSuccessful();
        $this->assertSame($event->id, $this->reminderFor()->id);
        $this->assertSame(1, NotificationEvent::query()->where('type', CostReminderSourceResolver::TYPE)->count());
        $this->artisan('schedule:list')->assertSuccessful();
        $events = collect(app(Schedule::class)->events());
        $reminder = $events->filter(fn ($entry): bool => str_contains($entry->command ?? '', 'crm:remind-overdue-lot-costs'))->sole();
        $this->assertSame('*/15 * * * *', $reminder->expression);
        $this->assertSame('Asia/Ho_Chi_Minh', $reminder->timezone);
        $this->assertTrue($reminder->withoutOverlapping);
        $recovery = $events->filter(fn ($entry): bool => str_contains($entry->command ?? '', 'crm:recover-lot-valuations'))->sole();
        $this->assertSame('* * * * *', $recovery->expression);
        $this->assertTrue($recovery->withoutOverlapping);
    }

    public function test_a_failure_after_the_daily_outbox_insert_rolls_back_the_day_claim_and_retry_creates_one_event(): void
    {
        $this->openingLots();
        $this->afterDue();
        $reached = false;
        Event::listen(QueryExecuted::class, function (QueryExecuted $query) use (&$reached): void {
            if (preg_match('/\Ainsert\s+(?:ignore\s+)?into\s+[`"]?notification_events\b/i', $query->sql)) {
                $reached = true;
                $this->assertSame(1, NotificationEvent::query()->where('type', CostReminderSourceResolver::TYPE)->count());
                throw new RuntimeException('Injected reminder failure after outbox insert.');
            }
        });
        try {
            app(LotCostReminders::class)->run();
            $this->fail('The outbox fault must roll back this recipient/day.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected reminder failure after outbox insert.', $exception->getMessage());
        } finally {
            Event::forget(QueryExecuted::class);
        }
        $this->assertTrue($reached);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(0, NotificationEvent::query()->where('type', CostReminderSourceResolver::TYPE)->count());
        $this->assertSame(1, app(LotCostReminders::class)->run()['created']);
        $this->assertSame(1, app(LotCostReminders::class)->run()['existing']);
        $this->assertSame(1, NotificationEvent::query()->where('type', CostReminderSourceResolver::TYPE)->count());
    }

    public function test_a_delayed_old_day_delivery_expires_before_the_next_days_digest_can_send(): void
    {
        $this->openingLots();
        $this->install();
        $this->afterDue();
        app(LotCostReminders::class)->run();
        $old = $this->reminderFor();
        app(DispatchNotificationEvent::class)->dispatch($old->id);
        $delivery = NotificationDelivery::query()->sole();
        $this->clock->advance('+1 day');
        $this->assertFalse(app(SendPushDelivery::class)->send($delivery->id));
        $this->assertSame('EXPIRED', $delivery->fresh()->status);
        $this->assertSame([], $this->gateway->sent);
        $this->assertSame(1, app(LotCostReminders::class)->run()['created']);
        $current = $this->reminderFor();
        app(DispatchNotificationEvent::class)->dispatch($current->id);
        $inbox = NotificationInbox::query()->where('event_id', $current->id)->sole();
        $currentDelivery = NotificationDelivery::query()->where('inbox_id', $inbox->id)->sole();
        $this->assertTrue(app(SendPushDelivery::class)->send($currentDelivery->id));
        $this->assertCount(1, $this->gateway->sent);
    }

    public function test_later_scope_changes_reuse_the_daily_event_without_rewriting_its_scope_or_conflicting_with_the_content_hash(): void
    {
        $this->openingLots();
        $this->afterDue();
        app(LotCostReminders::class)->run();
        $first = $this->reminderFor();
        $snapshot = $first->getRawOriginal();
        $other = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $this->openLotsAt($other, [['due' => '2026-12-05']], 'late-site');
        $this->assertSame(1, app(LotCostReminders::class)->run()['existing']);
        $this->assertSame($snapshot, $first->fresh()->getRawOriginal());
        $this->assertSame(1, NotificationEvent::query()->where('type', CostReminderSourceResolver::TYPE)->count());
    }
}
