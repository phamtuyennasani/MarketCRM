<?php

namespace Tests\Feature\Core\CostReminders;

use App\Models\NotificationDelivery;
use App\Models\NotificationInbox;
use App\Models\Permission;
use App\Models\StockEvent;
use App\Modules\Inventory\Notifications\CostReminderSourceResolver;
use App\Modules\Inventory\Notifications\LotCostReminders;
use App\Modules\Inventory\Services\OverdueLotCosts;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Actions\SendPushDelivery;
use App\Modules\Notifications\NotificationInboxService;
use App\Modules\Notifications\Sources\SourceRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DispatchTest extends CostReminderTestCase
{
    public function test_a_sold_out_lot_priced_at_zero_before_dispatch_creates_only_resolved_history_and_no_push_delivery(): void
    {
        $this->openingLots();
        $this->postSale($this->confirmed($this->input('2')), 'reminder-sell-before-price');
        $this->install();
        $this->afterDue();
        app(LotCostReminders::class)->run();
        $event = $this->reminderFor();
        $events = StockEvent::count();
        $this->price($this->lots[0], '0');
        $this->assertSame($events, StockEvent::count());
        $this->assertSame([], app(OverdueLotCosts::class)->lotIds($this->actor));
        $this->assertTrue(app(DispatchNotificationEvent::class)->dispatch($event->id));
        $inbox = NotificationInbox::query()->where('event_id', $event->id)->sole();
        $this->assertNotNull($inbox->resolved_at);
        $this->assertSame(0, NotificationDelivery::count());
        $this->assertSame([], $this->gateway->sent);
        $this->assertFalse(app(SourceRegistry::class)->require(CostReminderSourceResolver::TYPE)->isDeliverable($event->source_ref));
    }

    public function test_a_price_posted_after_dispatch_but_before_provider_send_cancels_the_pending_push(): void
    {
        $this->openingLots();
        $this->install();
        $this->afterDue();
        app(LotCostReminders::class)->run();
        $event = $this->reminderFor();
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $delivery = NotificationDelivery::query()->sole();
        $this->price($this->lots[0]);
        $this->assertFalse(app(SendPushDelivery::class)->send($delivery->id));
        $this->assertSame('CANCELLED', $delivery->fresh()->status);
        $this->assertSame('SOURCE_RESOLVED', $delivery->fresh()->error_code);
        $this->assertSame([], $this->gateway->sent);
        $inbox = NotificationInbox::query()->where('event_id', $event->id)->sole();
        $this->assertNotNull(app(NotificationInboxService::class)->detail($this->actor, $inbox->id)['resolved_at']);
    }

    public function test_pricing_part_of_a_digest_leaves_only_current_unknown_lots_and_sends_a_generic_payload_once(): void
    {
        $this->openingLots([['due' => '2026-12-05'], ['due' => '2026-12-05']]);
        $this->install();
        $this->afterDue();
        app(LotCostReminders::class)->run();
        $event = $this->reminderFor();
        $this->price($this->lots[0], '0', 'price-first-digest-lot');
        $this->assertSame([$this->lots[1]->id], app(OverdueLotCosts::class)->lotIds($this->actor));
        $this->assertSame(1, app(LotCostReminders::class)->run()['existing']);
        $this->assertSame($event->id, $this->reminderFor()->id);
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $delivery = NotificationDelivery::query()->sole();
        $this->assertTrue(app(SendPushDelivery::class)->send($delivery->id));
        $this->assertFalse(app(SendPushDelivery::class)->send($delivery->id));
        $this->assertCount(1, $this->gateway->sent);
        $payload = $this->gateway->sent[0]['payload'];
        $this->assertSame(['title' => 'MarketCRM', 'body' => 'Bạn có thông báo mới'], $payload['notification']);
        $this->assertSame(['notification_id', 'link_token'], array_keys($payload['data']));
        $this->assertStringNotContainsString($this->lots[0]->lot_code, json_encode($payload, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($this->lots[1]->lot_code, json_encode($payload, JSON_THROW_ON_ERROR));
        $this->price($this->lots[1], '12000', 'price-final-digest-lot');
        $this->assertFalse(app(SourceRegistry::class)->require(CostReminderSourceResolver::TYPE)->isActionable($event->source_ref));
    }

    /** @return array<string, array{string,string}> */
    public static function revokedScopes(): array
    {
        return ['view revoked' => ['costs.view', 'costs.view'], 'manage revoked' => ['costs.manage', 'costs.manage'],
            'notifications revoked' => ['notifications.view', 'costs.view'], 'assignment revoked' => ['assignment', 'costs.view'],
            'account disabled' => ['account', 'costs.view'], 'site stopped' => ['site', 'costs.view']];
    }

    #[DataProvider('revokedScopes')]
    public function test_current_cost_notification_and_operational_scope_is_rechecked_before_send_and_inbox_read(string $change, string $costPermission): void
    {
        $this->openingLots();
        $user = $this->recipient([$costPermission, 'notifications.view']);
        $this->install($user);
        $this->afterDue();
        app(LotCostReminders::class)->run();
        $event = $this->reminderFor($user);
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $inbox = NotificationInbox::query()->where('event_id', $event->id)->sole();
        $delivery = NotificationDelivery::query()->where('inbox_id', $inbox->id)->sole();
        if ($change === 'assignment') {
            $user->sites()->detach();
        } elseif ($change === 'account') {
            $user->forceFill(['is_active' => false])->save();
        } elseif ($change === 'site') {
            $this->site->update(['is_active' => false]);
        } else {
            $user->roles()->sole()->permissions()->detach(Permission::query()->where('code', $change)->sole());
        }
        $this->assertFalse(app(SendPushDelivery::class)->send($delivery->id));
        $this->assertSame([], $this->gateway->sent);
        if ($change === 'site') {
            $detail = app(NotificationInboxService::class)->detail($user, $inbox->id);
            $this->assertNotNull($detail['resolved_at']);
        } else {
            try {
                app(NotificationInboxService::class)->detail($user, $inbox->id);
                $this->fail('Revoked cost/notification ownership must not expose the inbox source.');
            } catch (HttpException $exception) {
                $this->assertSame(404, $exception->getStatusCode());
            }
        }
    }
}
