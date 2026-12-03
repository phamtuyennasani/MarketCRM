<?php

namespace Tests\Feature\Core\StockCounts;

use App\Models\NotificationDelivery;
use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockCount;
use App\Models\User;
use App\Modules\Inventory\Notifications\InventoryNotificationSourceResolver;
use App\Modules\Inventory\Notifications\StockCountNotifications;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Actions\RegisterPushInstallation;
use App\Modules\Notifications\Actions\SendPushDelivery;
use App\Modules\Notifications\Gateways\FakePushGateway;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Notifications\NotificationInboxService;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;

class NotificationsTest extends TestCase
{
    use AuthenticatesApiDevice;
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private FakePushGateway $gateway;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = new FakePushGateway;
        $this->app->instance(PushGateway::class, $this->gateway);
    }

    public function test_real_types_are_registered_and_producers_require_a_business_transaction(): void
    {
        foreach ([StockCountNotifications::SUBMITTED, StockCountNotifications::APPROVED, StockCountNotifications::RETURNED, StockCountNotifications::CLOSED] as $type) {
            $this->assertInstanceOf(InventoryNotificationSourceResolver::class, app(SourceRegistry::class)->require($type));
        }
        $count = $this->countFixture();
        $this->expectException(LogicException::class);
        app(StockCountNotifications::class)->submitted($count);
    }

    public function test_submitted_event_snapshots_only_assigned_approvers_and_repeated_producer_keeps_original_recipients(): void
    {
        $count = $this->countFixture();
        $manager = $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        $this->recipient($count->site, ['inventory.count']);
        $this->recipient($count->site, ['shifts.close']);
        $this->recipient($count->site, ['shifts.close', 'inventory.adjust'], active: false);
        $this->recipient($count->site, ['shifts.close', 'inventory.adjust'], notifications: false);
        $this->recipient(Site::factory()->create(), ['shifts.close', 'inventory.adjust']);
        $noRead = $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        $noRead->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'shifts.view')->sole());
        $event = DB::transaction(fn () => app(StockCountNotifications::class)->submitted($count));
        $this->assertSame([$manager->id], $event->recipient_ids);
        $this->assertSame('stocktake', $event->category);
        $this->assertSame(['id' => $count->id, 'version' => 2], $event->source_ref);
        $this->assertSame(hash('sha256', 'stock-count.submitted|'.$count->id.'|2'), $event->event_key);
        $late = $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        $again = DB::transaction(fn () => app(StockCountNotifications::class)->submitted($count));
        $this->assertSame($event->id, $again->id);
        $this->assertSame([$manager->id], $again->recipient_ids);
        $this->assertNotContains($late->id, $again->recipient_ids);
        $this->assertSame(1, NotificationEvent::count());
    }

    public function test_rollback_removes_the_business_transition_and_outbox_together(): void
    {
        $count = $this->countFixture('DRAFT');
        $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        try {
            DB::transaction(function () use ($count): void {
                $count->update(['status' => 'SUBMITTED', 'version' => 2, 'submitted_by' => $count->created_by, 'submitted_at' => app(Clock::class)->now()]);
                app(StockCountNotifications::class)->submitted($count);
                throw new RuntimeException('Rollback count submit.');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Rollback count submit.', $exception->getMessage());
        }
        $this->assertSame('DRAFT', $count->fresh()->status);
        $this->assertSame(0, NotificationEvent::count());
        $this->assertSame(0, NotificationInbox::count());
    }

    public function test_producer_reloads_persisted_state_and_rejects_forged_model_attributes(): void
    {
        $count = $this->countFixture('DRAFT');
        $count->forceFill(['status' => 'SUBMITTED', 'version' => 99, 'submitted_at' => app(Clock::class)->now()]);
        foreach ([fn () => app(StockCountNotifications::class)->submitted($count), fn () => app(StockCountNotifications::class)->approved($count),
            fn () => app(StockCountNotifications::class)->returned($count)] as $call) {
            try {
                DB::transaction($call);
                $this->fail('Only a real persisted transition may create an outbox event.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString('persisted business transition', $exception->getMessage());
            }
        }
        $this->assertSame(0, NotificationEvent::count());
    }

    public function test_submitted_reminder_is_resolved_before_dispatch_when_approval_has_already_completed(): void
    {
        $count = $this->countFixture();
        $manager = $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        $this->install($manager);
        $event = DB::transaction(fn () => app(StockCountNotifications::class)->submitted($count));
        $this->approve($count, $manager);
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $inbox = NotificationInbox::sole();
        $this->assertNotNull($inbox->resolved_at);
        $this->assertSame(0, NotificationDelivery::count());
        $detail = app(NotificationInboxService::class)->detail($manager, $inbox->id);
        $this->assertSame('/crm/stock-counts/'.$count->id, $detail['source']['route']);
    }

    public function test_submitted_delivery_rechecks_the_exact_version_before_provider_io(): void
    {
        $count = $this->countFixture();
        $manager = $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        $this->install($manager);
        $event = DB::transaction(fn () => app(StockCountNotifications::class)->submitted($count));
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $count->update(['version' => 3]);
        $delivery = NotificationDelivery::sole();
        $this->assertFalse(app(SendPushDelivery::class)->send($delivery->id));
        $this->assertSame('SOURCE_RESOLVED', $delivery->fresh()->error_code);
        $this->assertSame([], $this->gateway->sent);
    }

    public function test_approved_result_stays_deliverable_after_posted_using_approved_version_and_never_writes_stock_or_marks_read(): void
    {
        $count = $this->countFixture();
        $sender = User::query()->findOrFail($count->submitted_by);
        $manager = $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        $this->install($sender);
        $this->approve($count, $manager);
        $event = DB::transaction(fn () => app(StockCountNotifications::class)->approved($count));
        $this->assertEqualsCanonicalizing([$sender->id, $manager->id], $event->recipient_ids);
        $count->update(['status' => 'POSTING', 'posting_by' => $manager->id, 'posting_at' => app(Clock::class)->now()]);
        $resolver = app(SourceRegistry::class)->require($event->type);
        $this->assertTrue($resolver->isDeliverable($event->source_ref));
        $count->update(['status' => 'POSTED', 'version' => 4, 'posted_by' => $manager->id, 'posted_at' => app(Clock::class)->now()]);
        $this->assertSame(['id' => $count->id, 'version' => 3], $event->source_ref);
        $this->assertFalse($resolver->isActionable($event->source_ref));
        $this->assertTrue($resolver->isDeliverable($event->source_ref));
        $before = $this->ledgerCounts();
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $inbox = NotificationInbox::query()->where('user_id', $sender->id)->sole();
        $this->assertNotNull($inbox->resolved_at);
        $this->assertTrue(app(SendPushDelivery::class)->send(NotificationDelivery::sole()->id));
        $this->assertCount(1, $this->gateway->sent);
        $this->assertSame(['notification_id', 'link_token'], array_keys($this->gateway->sent[0]['payload']['data']));
        $this->assertNull($inbox->fresh()->read_at);
        $this->assertSame($before, $this->ledgerCounts());
        $again = DB::transaction(fn () => app(StockCountNotifications::class)->approved($count->fresh()));
        $this->assertSame($event->id, $again->id);
        $this->assertSame(1, NotificationEvent::count());
    }

    public function test_returned_count_targets_only_the_sender_and_old_reminder_stops_after_resubmission(): void
    {
        $count = $this->countFixture();
        $sender = User::query()->findOrFail($count->submitted_by);
        $manager = $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        $this->install($sender);
        $count->update(['status' => 'DRAFT', 'version' => 3, 'returned_by' => $manager->id, 'returned_at' => app(Clock::class)->now(), 'return_reason' => 'PRIVATE-REASON']);
        $event = DB::transaction(fn () => app(StockCountNotifications::class)->returned($count));
        $this->assertSame([$sender->id], $event->recipient_ids);
        $resolver = app(SourceRegistry::class)->require($event->type);
        $this->assertTrue($resolver->isActionable($event->source_ref));
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $count->update(['status' => 'SUBMITTED', 'version' => 4]);
        $this->assertTrue($resolver->canView($sender, $event->source_ref, $event->site_ids));
        $this->assertFalse($resolver->isDeliverable($event->source_ref));
        $this->assertFalse(app(SendPushDelivery::class)->send(NotificationDelivery::sole()->id));
        $this->assertSame([], $this->gateway->sent);
        $this->assertStringNotContainsString('PRIVATE-REASON', json_encode($resolver->describe($sender, $event->source_ref, $event->site_ids), JSON_THROW_ON_ERROR));
    }

    public function test_closed_snapshot_result_is_deliverable_and_links_to_the_current_authorized_close_report(): void
    {
        $count = $this->countFixture();
        $sender = User::query()->findOrFail($count->submitted_by);
        $manager = $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        $this->install($sender);
        $this->approve($count, $manager);
        $count->update(['status' => 'POSTED', 'version' => 4, 'posted_by' => $manager->id, 'posted_at' => app(Clock::class)->now()]);
        $count->shift->update(['status' => 'CLOSED', 'closed_by' => $manager->id, 'closed_at' => app(Clock::class)->now()]);
        $snapshot = ShiftCloseSnapshot::factory()->create(['stock_count_id' => $count->id, 'site_id' => $count->site_id, 'shift_id' => $count->shift_id, 'business_period_id' => $count->business_period_id, 'stock_count_version' => 3]);
        $event = DB::transaction(fn () => app(StockCountNotifications::class)->closed($snapshot));
        $this->assertSame('shift', $event->category);
        $this->assertSame(['id' => $snapshot->id, 'version' => 1], $event->source_ref);
        $this->assertEqualsCanonicalizing([$sender->id, $manager->id], $event->recipient_ids);
        $resolver = app(SourceRegistry::class)->require($event->type);
        $this->assertFalse($resolver->isActionable($event->source_ref));
        $this->assertTrue($resolver->isDeliverable($event->source_ref));
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $inbox = NotificationInbox::query()->where('user_id', $sender->id)->sole();
        $this->assertSame('/crm/shifts/'.$count->shift_id.'/close-report', app(NotificationInboxService::class)->detail($sender, $inbox->id)['source']['route']);
        $this->assertTrue(app(SendPushDelivery::class)->send(NotificationDelivery::sole()->id));
        $this->assertNull($inbox->fresh()->read_at);
    }

    public function test_current_acl_is_checked_at_dispatch_send_and_detail_and_late_assignees_receive_no_history(): void
    {
        $count = $this->countFixture();
        $kept = $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        $revoked = $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        $this->install($kept);
        $event = DB::transaction(fn () => app(StockCountNotifications::class)->submitted($count));
        $revoked->sites()->detach();
        $late = $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $this->assertSame([$kept->id], NotificationInbox::query()->pluck('user_id')->all());
        $this->assertFalse(NotificationInbox::query()->whereIn('user_id', [$revoked->id, $late->id])->exists());
        $kept->load('roles.permissions', 'sites');
        $kept->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'stock.view')->sole());
        $this->assertFalse(app(SendPushDelivery::class)->send(NotificationDelivery::sole()->id));
        $this->assertSame([], $this->gateway->sent);
        try {
            app(NotificationInboxService::class)->detail($kept, NotificationInbox::sole()->id);
            $this->fail('An old notification does not grant source access.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }

    public function test_source_rejects_forged_scope_future_version_and_extra_fields_and_late_recovery_only_creates_history(): void
    {
        $count = $this->countFixture();
        $manager = $this->recipient($count->site, ['shifts.close', 'inventory.adjust']);
        $this->install($manager);
        $event = DB::transaction(fn () => app(StockCountNotifications::class)->submitted($count));
        $resolver = app(SourceRegistry::class)->require($event->type);
        $this->assertFalse($resolver->canView($manager, $event->source_ref, [Site::factory()->create()->id]));
        $this->assertFalse($resolver->canView($manager, ['id' => $count->id, 'version' => 3], $event->site_ids));
        $this->assertFalse($resolver->canView($manager, [...$event->source_ref, 'route' => 'https://attacker.test'], $event->site_ids));
        $event->update(['expires_at' => app(Clock::class)->now()->modify('-1 second')]);
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $this->assertSame(1, NotificationInbox::count());
        $this->assertSame(0, NotificationDelivery::count());
        $this->assertSame([], $this->gateway->sent);
    }

    private function countFixture(string $status = 'SUBMITTED'): StockCount
    {
        $site = Site::factory()->create();
        $sender = $this->recipient($site, ['inventory.count']);
        $shift = Shift::factory()->counting()->create(['site_id' => $site->id]);

        return StockCount::factory()->create(['site_id' => $site->id, 'shift_id' => $shift->id, 'created_by' => $sender->id, 'status' => $status,
            'version' => $status === 'SUBMITTED' ? 2 : 1, 'submitted_by' => $status === 'SUBMITTED' ? $sender->id : null,
            'submitted_at' => $status === 'SUBMITTED' ? app(Clock::class)->now() : null]);
    }

    private function approve(StockCount $count, User $manager): void
    {
        $count->update(['status' => 'APPROVED', 'version' => 3, 'approved_version' => 3, 'approved_by' => $manager->id,
            'approved_at' => app(Clock::class)->now(), 'approved_fingerprint' => hash('sha256', 'approved-fixture')]);
    }

    private function recipient(Site $site, array $permissions, bool $active = true, bool $notifications = true): User
    {
        $user = User::factory()->create(['is_active' => $active]);
        $role = Role::factory()->create();
        foreach (array_unique(['stock.view', 'shifts.view', ...($notifications ? ['notifications.view'] : []), ...$permissions]) as $code) {
            $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'is_site_scoped' => true]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->attach($role);
        $user->sites()->attach($site);

        return $user;
    }

    private function install(User $user): void
    {
        $device = $this->authenticateApiDevice($user);
        app(RegisterPushInstallation::class)->register($user, $device, (string) Str::uuid(),
            ['fid' => 'count-notification-'.Str::random(32), 'platform' => 'android', 'permission_status' => 'authorized']);
    }

    private function ledgerCounts(): array
    {
        return array_map(fn (string $table): int => DB::table($table)->count(), ['stock_events', 'stock_movements', 'request_results', 'audit_logs']);
    }
}
