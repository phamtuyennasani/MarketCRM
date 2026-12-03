<?php

namespace Tests\Feature\Core\TransferCompensations;

use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\Permission;
use App\Models\Reason;
use App\Models\Site;
use App\Models\TransferCompensation;
use App\Modules\Inventory\Actions\PostWaste;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Gateways\FakePushGateway;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Notifications\NotificationInboxService;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Transfers\Notifications\TransferCompensationNotifications;
use App\Modules\Transfers\Notifications\TransferCompensationSourceResolver;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class NotificationsTest extends TransferCompensationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(PushGateway::class, new FakePushGateway);
    }

    private function enableEndpointNotifications(): void
    {
        $permission = Permission::query()->where('code', 'notifications.view')->sole();
        foreach ([$this->sourceOperator, $this->destinationOperator] as $actor) {
            $actor->roles()->sole()->permissions()->syncWithoutDetaching([$permission->id]);
        }
    }

    public function test_real_producers_snapshot_only_authorized_endpoints_and_confirmations_notify_the_other_endpoint(): void
    {
        $transfer = $this->compensationFixture();
        $this->enableEndpointNotifications();
        $this->operator(Site::factory()->create(), ['transfers.view', 'transfers.reconcile', 'notifications.view']);
        $this->operator($this->destination, ['transfers.reconcile', 'notifications.view']);
        $this->operator($this->destination, ['transfers.view', 'notifications.view']);
        foreach ([TransferCompensationNotifications::CREATED, TransferCompensationNotifications::CONFIRMED,
            TransferCompensationNotifications::POSTED, TransferCompensationNotifications::CANCELLED] as $type) {
            $this->assertInstanceOf(TransferCompensationSourceResolver::class, app(SourceRegistry::class)->require($type));
        }
        $case = $this->createCompensation($transfer);
        $event = NotificationEvent::query()->where('type', TransferCompensationNotifications::CREATED)->sole();
        $this->assertEqualsCanonicalizing([$this->actor->id, $this->sourceOperator->id, $this->destinationOperator->id], $event->recipient_ids);
        $late = $this->operator($this->site, ['transfers.view', 'transfers.reconcile', 'notifications.view']);
        $again = DB::transaction(fn () => app(TransferCompensationNotifications::class)->created(TransferCompensation::query()->findOrFail($case['compensation_id'])));
        $this->assertSame($event->id, $again->id);
        $this->assertSame($event->recipient_ids, $again->recipient_ids);
        $this->assertNotContains($late->id, $again->recipient_ids);
        $confirmed = $this->confirmCompensation($transfer, $case, true);
        $confirmationEvent = NotificationEvent::query()->where('type', TransferCompensationNotifications::CONFIRMED)
            ->where('source_ref->id', $confirmed['confirmation_id'])->sole();
        $this->assertEqualsCanonicalizing([$this->actor->id, $this->destinationOperator->id], $confirmationEvent->recipient_ids);
        $this->assertNotContains($this->sourceOperator->id, $confirmationEvent->recipient_ids);
        $this->expectException(LogicException::class);
        app(TransferCompensationNotifications::class)->created(TransferCompensation::query()->findOrFail($case['compensation_id']));
    }

    public function test_a_changed_source_basis_resolves_old_confirmation_reminders_without_a_stock_write(): void
    {
        $transfer = $this->compensationFixture(countCorrection: false);
        $this->enableEndpointNotifications();
        $case = $this->createCompensation($transfer, $this->compensationInput($transfer, '0.4'));
        $confirmed = $this->confirmCompensation($transfer, $case, true);
        $this->confirmCompensation($transfer, $case, false);
        $event = NotificationEvent::query()->where('type', TransferCompensationNotifications::CONFIRMED)
            ->where('source_ref->id', $confirmed['confirmation_id'])->sole();
        $resolver = app(SourceRegistry::class)->require($event->type);
        $this->assertTrue($resolver->isActionable($event->source_ref));
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        app(PostWaste::class)->handle($this->actor, 'notification-source-changed', ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty' => '0.1', 'reason_id' => $reason->id]]]);
        $this->assertFalse($resolver->isActionable($event->source_ref));
        $this->assertFalse($resolver->isDeliverable($event->source_ref));
        $this->assertSame(['SOURCE' => false, 'DESTINATION' => true], $this->facts($transfer, $case)['confirmation_valid']);
        $before = DB::table('stock_movements')->count();
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $inbox = NotificationInbox::query()->where('event_id', $event->id)->where('user_id', $this->destinationOperator->id)->sole();
        $this->assertNotNull($inbox->resolved_at);
        $this->assertSame(0, DB::table('notification_deliveries')->where('inbox_id', $inbox->id)->count());
        $this->assertSame($before, DB::table('stock_movements')->count());
    }

    public function test_posted_chain_result_has_one_outbox_event_and_inbox_links_recheck_current_read_scope(): void
    {
        $transfer = $this->compensationFixture();
        $this->enableEndpointNotifications();
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $this->resolveCompensation($transfer, $case);
        $event = NotificationEvent::query()->where('type', TransferCompensationNotifications::POSTED)->sole();
        $this->assertEqualsCanonicalizing([$this->actor->id, $this->sourceOperator->id, $this->destinationOperator->id], $event->recipient_ids);
        $again = DB::transaction(fn () => app(TransferCompensationNotifications::class)->posted(TransferCompensation::query()->findOrFail($case['compensation_id'])));
        $this->assertSame($event->id, $again->id);
        $this->assertSame(1, NotificationEvent::query()->where('type', TransferCompensationNotifications::POSTED)->count());
        $resolver = app(SourceRegistry::class)->require($event->type);
        $this->assertFalse($resolver->isActionable($event->source_ref));
        $this->assertTrue($resolver->isDeliverable($event->source_ref));
        $this->assertSame('/crm/transfers/'.$transfer->id.'/compensations/'.$case['compensation_id'],
            $resolver->describe($this->destinationOperator, $event->source_ref, $event->site_ids)['route']);
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $inbox = NotificationInbox::query()->where('event_id', $event->id)->where('user_id', $this->destinationOperator->id)->sole();
        $this->assertNotEmpty(app(NotificationInboxService::class)->detail($this->destinationOperator, $inbox->id));
        $this->destinationOperator->sites()->detach();
        $this->assertFalse($resolver->canView($this->destinationOperator, $event->source_ref, $event->site_ids));
        try {
            app(NotificationInboxService::class)->detail($this->destinationOperator, $inbox->id);
            $this->fail('The inbox must not reveal a source after endpoint access is revoked.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }
}
