<?php

namespace Tests\Feature\Core\Transfers;

use App\Models\AuditLog;
use App\Models\NotificationDelivery;
use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\TransferDiscrepancy;
use App\Models\TransferReceipt;
use App\Models\User;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Actions\RegisterPushInstallation;
use App\Modules\Notifications\Actions\SendPushDelivery;
use App\Modules\Notifications\Gateways\FakePushGateway;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Notifications\NotificationInboxService;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Transfers\Actions\CompleteTransferInspection;
use App\Modules\Transfers\Notifications\TransferNotifications;
use App\Modules\Transfers\Notifications\TransferSourceResolver;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\AuthenticatesApiDevice;

class NotificationsTest extends TransferTestCase
{
    use AuthenticatesApiDevice;

    private FakePushGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = new FakePushGateway;
        $this->app->instance(PushGateway::class, $this->gateway);
    }

    public function test_real_types_are_registered_and_producer_requires_business_transaction(): void
    {
        foreach ([TransferNotifications::DISPATCHED, TransferNotifications::RECEIVED, TransferNotifications::DISCREPANCY] as $type) {
            $this->assertInstanceOf(TransferSourceResolver::class, app(SourceRegistry::class)->require($type));
        }
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->expectException(LogicException::class);
        app(TransferNotifications::class)->dispatched($transfer);
    }

    public function test_dispatch_snapshots_only_current_destination_receivers_and_repeat_keeps_original_recipients(): void
    {
        $this->transferStock();
        $receiver = $this->recipient($this->destination, ['transfers.receive']);
        $this->recipient($this->site, ['transfers.receive']);
        $this->recipient($this->destination, ['transfers.reconcile']);
        $this->recipient($this->destination, ['transfers.receive'], notifications: false);
        $this->recipient($this->destination, ['transfers.receive'], active: false);
        $this->recipient(Site::factory()->create(), ['transfers.receive']);
        $noRead = $this->recipient($this->destination, ['transfers.receive']);
        $noRead->roles()->sole()->permissions()->detach(Permission::where('code', 'transfers.view')->sole());
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $event = NotificationEvent::where('type', TransferNotifications::DISPATCHED)->sole();
        $this->assertEqualsCanonicalizing([$this->actor->id, $receiver->id], $event->recipient_ids);
        $this->assertSame('transfer', $event->category);
        $this->assertSame(['id' => $transfer->id, 'version' => $transfer->dispatched_version], $event->source_ref);
        $this->assertSame(hash('sha256', 'transfer.dispatched|'.$transfer->id.'|'.$transfer->dispatched_version), $event->event_key);
        $late = $this->recipient($this->destination, ['transfers.receive']);
        $again = DB::transaction(fn () => app(TransferNotifications::class)->dispatched($transfer));
        $this->assertSame($event->id, $again->id);
        $this->assertSame($event->recipient_ids, $again->recipient_ids);
        $this->assertNotContains($late->id, $again->recipient_ids);
    }

    public function test_producer_reloads_database_and_forged_dispatch_does_not_create_event(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $transfer->forceFill(['status' => 'IN_TRANSIT', 'version' => 2, 'dispatched_version' => 2,
            'dispatched_at' => app(Clock::class)->now(), 'dispatched_by' => $this->actor->id]);
        try {
            DB::transaction(fn () => app(TransferNotifications::class)->dispatched($transfer));
            $this->fail('A client model cannot invent a dispatch transition.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('persisted dispatch', $exception->getMessage());
        }
        $this->assertSame(0, NotificationEvent::where('type', TransferNotifications::DISPATCHED)->count());
    }

    public function test_rollback_keeps_dispatch_stock_transition_and_outbox_atomic(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $before = DB::table('stock_movements')->count();
        $event = 'eloquent.created: '.AuditLog::class;
        Event::listen($event, function (AuditLog $audit): void {
            if ($audit->operation === 'transfers.dispatch' && $audit->action === 'transfers.dispatch') {
                $this->assertSame(1, NotificationEvent::where('type', TransferNotifications::DISPATCHED)->count());
                throw new RuntimeException('Rollback transfer dispatch and notification.');
            }
        });
        try {
            $this->dispatchTransfer($transfer);
            $this->fail('The outbox write fault must abort the real dispatch.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Rollback transfer dispatch and notification.', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertSame('DRAFT', $transfer->fresh()->status);
        $this->assertSame($before, DB::table('stock_movements')->count());
        $this->assertSame(0, NotificationEvent::where('type', TransferNotifications::DISPATCHED)->count());
    }

    public function test_completed_dispatch_resolves_reminder_without_push_but_receipt_stays_deliverable(): void
    {
        $this->transferStock();
        $receiver = $this->recipient($this->destination, ['transfers.receive']);
        $this->install($receiver);
        $sender = $this->recipient($this->site, ['transfers.create']);
        $this->install($sender);
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $dispatch = NotificationEvent::where('type', TransferNotifications::DISPATCHED)->sole();
        $this->receiveTransfer($transfer);
        $receipt = NotificationEvent::where('type', TransferNotifications::RECEIVED)->sole();
        app(DispatchNotificationEvent::class)->dispatch($dispatch->id);
        $inbox = NotificationInbox::where('event_id', $dispatch->id)->where('user_id', $receiver->id)->sole();
        $this->assertNotNull($inbox->resolved_at);
        $this->assertSame(0, NotificationDelivery::where('inbox_id', $inbox->id)->count());
        $resolver = app(SourceRegistry::class)->require($receipt->type);
        $this->assertFalse($resolver->isActionable($receipt->source_ref));
        $this->assertTrue($resolver->isDeliverable($receipt->source_ref));
        $before = $this->ledgerCounts();
        app(DispatchNotificationEvent::class)->dispatch($receipt->id);
        $receiptInbox = NotificationInbox::where('event_id', $receipt->id)->where('user_id', $sender->id)->sole();
        $this->assertNotNull($receiptInbox->resolved_at);
        $this->assertTrue(app(SendPushDelivery::class)->send(NotificationDelivery::where('inbox_id', $receiptInbox->id)->sole()->id));
        $this->assertCount(1, $this->gateway->sent);
        $this->assertSame(['notification_id', 'link_token'], array_keys($this->gateway->sent[0]['payload']['data']));
        $this->assertNull($receiptInbox->fresh()->read_at);
        $this->assertSame($before, $this->ledgerCounts());
        $this->assertSame($receipt->id, DB::transaction(fn () => app(TransferNotifications::class)->received(TransferReceipt::sole()))->id);
    }

    public function test_current_acl_is_rechecked_before_provider_io_and_detail_with_no_late_history(): void
    {
        $this->transferStock();
        $kept = $this->recipient($this->destination, ['transfers.receive']);
        $revoked = $this->recipient($this->destination, ['transfers.receive']);
        $this->install($kept);
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $event = NotificationEvent::where('type', TransferNotifications::DISPATCHED)->sole();
        $revoked->sites()->detach();
        $late = $this->recipient($this->destination, ['transfers.receive']);
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $this->assertFalse(NotificationInbox::where('event_id', $event->id)->whereIn('user_id', [$revoked->id, $late->id])->exists());
        $inbox = NotificationInbox::where('event_id', $event->id)->where('user_id', $kept->id)->sole();
        $kept->roles()->sole()->permissions()->detach(Permission::where('code', 'transfers.view')->sole());
        $this->assertFalse(app(SendPushDelivery::class)->send(NotificationDelivery::where('inbox_id', $inbox->id)->sole()->id));
        $this->assertSame([], $this->gateway->sent);
        try {
            app(NotificationInboxService::class)->detail($kept, $inbox->id);
            $this->fail('Notification history does not grant source read access.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }

    public function test_source_rejects_forged_scope_version_extra_fields_and_expired_events_only_create_inbox(): void
    {
        $this->transferStock();
        $receiver = $this->recipient($this->destination, ['transfers.receive']);
        $this->install($receiver);
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $event = NotificationEvent::where('type', TransferNotifications::DISPATCHED)->sole();
        $resolver = app(SourceRegistry::class)->require($event->type);
        $this->assertFalse($resolver->canView($receiver, $event->source_ref, [Site::factory()->create()->id]));
        $this->assertFalse($resolver->canView($receiver, ['id' => $transfer->id, 'version' => 999], $event->site_ids));
        $this->assertFalse($resolver->canView($receiver, [...$event->source_ref, 'route' => 'https://attacker.test'], $event->site_ids));
        $description = $resolver->describe($receiver, $event->source_ref, $event->site_ids);
        $this->assertSame('/crm/transfers/'.$transfer->id, $description['route']);
        foreach (['qty', 'unit_cost', 'supplier', 'source_manifest'] as $hidden) {
            $this->assertStringNotContainsString($hidden, json_encode($description, JSON_THROW_ON_ERROR));
        }
        $event->update(['expires_at' => app(Clock::class)->now()->modify('-1 second')]);
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $inbox = NotificationInbox::where('event_id', $event->id)->where('user_id', $receiver->id)->sole();
        $this->assertSame(0, NotificationDelivery::where('inbox_id', $inbox->id)->count());
        $this->assertSame([], $this->gateway->sent);
    }

    public function test_short_discrepancy_is_one_declaration_event_even_when_progress_version_changes(): void
    {
        $this->transferStock();
        $manager = $this->recipient($this->site, ['transfers.reconcile']);
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        app(CompleteTransferInspection::class)->handle($this->actor, $transfer->id, 'notification-inspection', ['version' => $transfer->version,
            'expected_shift_id' => $this->destinationShift, 'reason' => 'Kiểm xong còn thiếu, chờ xác minh']);
        $discrepancy = TransferDiscrepancy::sole();
        $event = NotificationEvent::where('type', TransferNotifications::DISCREPANCY)->sole();
        $this->assertContains($manager->id, $event->recipient_ids);
        $this->assertSame(['id' => $discrepancy->id, 'version' => 1], $event->source_ref);
        $resolver = app(SourceRegistry::class)->require($event->type);
        $this->assertTrue($resolver->isActionable($event->source_ref));
        $discrepancy->update(['status' => 'RESOLVED', 'unresolved_qty' => '0', 'version' => 2]);
        $this->assertFalse($resolver->isDeliverable($event->source_ref));
        $this->assertTrue($resolver->canView($manager, $event->source_ref, $event->site_ids));
        $again = DB::transaction(fn () => app(TransferNotifications::class)->discrepancy($discrepancy));
        $this->assertSame($event->id, $again->id);
        $this->assertSame(1, NotificationEvent::where('type', TransferNotifications::DISCREPANCY)->count());
    }

    private function recipient(Site $site, array $permissions, bool $active = true, bool $notifications = true): User
    {
        $user = User::factory()->create(['is_active' => $active]);
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::whereIn('code', ['transfers.view', ...($notifications ? ['notifications.view'] : []), ...$permissions])->pluck('id'));
        $user->roles()->attach($role);
        $user->sites()->attach($site);

        return $user;
    }

    private function install(User $user): void
    {
        $device = $this->authenticateApiDevice($user);
        app(RegisterPushInstallation::class)->register($user, $device, (string) Str::uuid(),
            ['fid' => 'transfer-notification-'.Str::random(32), 'platform' => 'android', 'permission_status' => 'authorized']);
    }

    private function ledgerCounts(): array
    {
        return array_map(fn (string $table): int => DB::table($table)->count(), ['stock_events', 'stock_movements', 'request_results', 'audit_logs']);
    }
}
