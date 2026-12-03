<?php

namespace Tests\Feature\Core\Purchasing;

use App\Models\GoodsReceipt;
use App\Models\NotificationDelivery;
use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\Permission;
use App\Models\PurchasePlan;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use App\Modules\Notifications\Actions\RegisterPushInstallation;
use App\Modules\Notifications\NotificationInboxService;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Purchasing\Notifications\PurchasingNotifications;
use App\Modules\Purchasing\Notifications\PurchasingSourceResolver;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Auth\Access\AuthorizationException;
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

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    public function test_real_source_types_are_registered_and_producer_requires_business_transaction(): void
    {
        foreach ([PurchasingNotifications::SENT, PurchasingNotifications::COMPLETED, PurchasingNotifications::DISCREPANCY] as $type) {
            $this->assertInstanceOf(PurchasingSourceResolver::class, app(SourceRegistry::class)->require($type));
        }
        $plan = PurchasePlan::factory()->sent()->create();
        $this->expectException(LogicException::class);
        app(PurchasingNotifications::class)->sent($plan);
    }

    public function test_sent_event_snapshots_active_assigned_receivers_and_repeated_producer_preserves_that_snapshot(): void
    {
        $plan = PurchasePlan::factory()->sent()->create(['version' => 2]);
        $viewer = $this->recipient($plan->site, ['goods-receipts.view']);
        $creator = $this->recipient($plan->site, ['goods-receipts.create']);
        $this->recipient($plan->site, ['purchase-plans.view']);
        $this->recipient($plan->site, ['goods-receipts.view'], active: false);
        $this->recipient(Site::factory()->create(), ['goods-receipts.view']);
        $this->recipient($plan->site, ['goods-receipts.view'], notifications: false);
        $event = DB::transaction(fn () => app(PurchasingNotifications::class)->sent($plan));
        $this->assertSame(hash('sha256', 'purchase-plan.sent|'.$plan->id.'|2'), $event->event_key);
        $this->assertSame('purchase', $event->category);
        $this->assertSame(['id' => $plan->id, 'version' => 2], $event->source_ref);
        $this->assertSame([$plan->site_id], $event->site_ids);
        $this->assertEqualsCanonicalizing([$viewer->id, $creator->id], $event->recipient_ids);
        $late = $this->recipient($plan->site, ['goods-receipts.view']);
        $again = DB::transaction(fn () => app(PurchasingNotifications::class)->sent($plan));
        $this->assertSame($event->id, $again->id);
        $this->assertSame($event->recipient_ids, $again->recipient_ids);
        $this->assertNotContains($late->id, $again->recipient_ids);
        $this->assertSame(1, NotificationEvent::count());
    }

    public function test_business_rollback_removes_both_source_transition_and_real_outbox_event(): void
    {
        $plan = PurchasePlan::factory()->create();
        $this->recipient($plan->site, ['goods-receipts.view']);
        try {
            DB::transaction(function () use ($plan): void {
                $plan->update(['status' => 'SENT', 'sent_by' => $plan->created_by, 'sent_at' => app(Clock::class)->now(), 'version' => 2]);
                app(PurchasingNotifications::class)->sent($plan);
                throw new RuntimeException('Abort purchase transition.');
            });
            $this->fail('The source owner must roll back the notification with the transition.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Abort purchase transition.', $exception->getMessage());
        }
        $this->assertSame('DRAFT', $plan->fresh()->status);
        $this->assertSame(1, $plan->fresh()->version);
        $this->assertSame(0, NotificationEvent::count());
        $this->assertSame(0, NotificationInbox::count());
    }

    public function test_producer_reloads_persisted_source_and_rejects_unpersisted_or_wrong_transition(): void
    {
        $draft = PurchasePlan::factory()->create();
        $draft->forceFill(['status' => 'SENT', 'sent_at' => app(Clock::class)->now(), 'version' => 999]);
        $receipt = GoodsReceipt::factory()->create();
        foreach ([fn () => app(PurchasingNotifications::class)->sent($draft),
            fn () => app(PurchasingNotifications::class)->completed($draft),
            fn () => app(PurchasingNotifications::class)->discrepancy($receipt)] as $producer) {
            try {
                DB::transaction($producer);
                $this->fail('Only a persisted matching transition can emit an event.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString('persisted business transition', $exception->getMessage());
            }
        }
        $this->assertSame(0, NotificationEvent::count());
    }

    public function test_dispatch_rechecks_assignments_and_does_not_add_receivers_who_joined_after_the_transition(): void
    {
        $plan = PurchasePlan::factory()->sent()->create();
        $kept = $this->recipient($plan->site, ['goods-receipts.create']);
        $revoked = $this->recipient($plan->site, ['goods-receipts.view']);
        $event = DB::transaction(fn () => app(PurchasingNotifications::class)->sent($plan));
        $revoked->sites()->detach();
        $late = $this->recipient($plan->site, ['goods-receipts.view']);
        $this->assertTrue(app(DispatchNotificationEvent::class)->dispatch($event->id));
        $this->assertFalse(app(DispatchNotificationEvent::class)->dispatch($event->id));
        $this->assertSame([$kept->id], NotificationInbox::query()->pluck('user_id')->all());
        $this->assertFalse(NotificationInbox::query()->whereIn('user_id', [$revoked->id, $late->id])->exists());
        $inbox = NotificationInbox::sole();
        $this->assertNull($inbox->resolved_at);
        $description = app(NotificationInboxService::class)->detail($kept, $inbox->id);
        $this->assertSame('/crm/purchase-plans/'.$plan->id, $description['source']['route']);
    }

    public function test_sent_source_stays_actionable_only_while_sent_or_partial_and_old_version_remains_readable(): void
    {
        $plan = PurchasePlan::factory()->sent()->create(['version' => 2]);
        $user = $this->recipient($plan->site, ['goods-receipts.create']);
        $event = DB::transaction(fn () => app(PurchasingNotifications::class)->sent($plan));
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $resolver = app(SourceRegistry::class)->require(PurchasingNotifications::SENT);
        $this->assertTrue($resolver->isActionable($event->source_ref));
        $plan->update(['status' => 'PARTIAL', 'version' => 3]);
        $this->assertTrue($resolver->isActionable($event->source_ref));
        $plan->update(['status' => 'RECEIVED', 'completed_at' => app(Clock::class)->now(), 'version' => 4]);
        $this->assertFalse($resolver->isActionable($event->source_ref));
        $this->assertTrue($resolver->canView($user, $event->source_ref, [$plan->site_id]));
        $detail = app(NotificationInboxService::class)->detail($user, NotificationInbox::sole()->id);
        $this->assertNotNull($detail['resolved_at']);
        $this->assertNull($detail['read_at']);
    }

    public function test_completion_targets_plan_readers_and_pushes_the_result_without_requiring_further_action(): void
    {
        $plan = PurchasePlan::factory()->sent()->create(['status' => 'RECEIVED', 'completed_at' => app(Clock::class)->now(), 'version' => 3]);
        $reader = $this->recipient($plan->site, ['purchase-plans.view']);
        $this->recipient($plan->site, ['goods-receipts.create']);
        $this->install($reader);
        $event = DB::transaction(fn () => app(PurchasingNotifications::class)->completed($plan));
        $this->assertSame([$reader->id], $event->recipient_ids);
        $this->assertSame('purchase-plan.completed', $event->type);
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $inbox = NotificationInbox::sole();
        $this->assertSame($reader->id, $inbox->user_id);
        $this->assertNotNull($inbox->resolved_at);
        $this->assertNull($inbox->read_at);
        $this->assertSame(1, NotificationDelivery::count());
        $this->assertTrue(app(SourceRegistry::class)->require($event->type)->isDeliverable($event->source_ref));
        $this->assertSame('/crm/purchase-plans/'.$plan->id, app(NotificationInboxService::class)->detail($reader, $inbox->id)['source']['route']);
    }

    public function test_discrepancy_targets_assigned_managers_with_receipt_read_permission_and_does_not_rely_on_write_permission_to_read(): void
    {
        $receipt = GoodsReceipt::factory()->create(['has_discrepancy' => true]);
        $manager = $this->recipient($receipt->site, ['purchase-plans.manage', 'goods-receipts.view']);
        $staff = $this->recipient($receipt->site, ['goods-receipts.view']);
        $writeOnly = $this->recipient($receipt->site, ['purchase-plans.manage']);
        $this->recipient(Site::factory()->create(), ['purchase-plans.manage', 'goods-receipts.view']);
        $this->install($manager);
        $event = DB::transaction(fn () => app(PurchasingNotifications::class)->discrepancy($receipt));
        $this->assertSame([$manager->id], $event->recipient_ids);
        $this->assertSame('goods-receipt.discrepancy', $event->type);
        $resolver = app(SourceRegistry::class)->require($event->type);
        $this->assertTrue($resolver->canView($staff, $event->source_ref, $event->site_ids));
        $this->assertFalse($resolver->canView($writeOnly, $event->source_ref, $event->site_ids));
        $this->assertFalse($resolver->isActionable($event->source_ref));
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $this->assertNotNull(NotificationInbox::sole()->resolved_at);
        $this->assertSame(1, NotificationDelivery::count());
        $this->assertTrue($resolver->isDeliverable($event->source_ref));
        $detail = app(NotificationInboxService::class)->detail($manager, NotificationInbox::sole()->id);
        $this->assertSame('/crm/goods-receipts/'.$receipt->id, $detail['source']['route']);
        $manager->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'purchase-plans.manage')->sole());
        $this->assertTrue($resolver->canView($manager, $event->source_ref, $event->site_ids));
        $manager->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'goods-receipts.view')->sole());
        try {
            app(NotificationInboxService::class)->detail($manager, NotificationInbox::sole()->id);
            $this->fail('An old inbox does not grant access after source read permission is revoked.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }

    public function test_source_rejects_forged_sites_missing_documents_future_versions_and_extra_payload_without_leaking_notes_or_costs(): void
    {
        $plan = PurchasePlan::factory()->sent()->create(['version' => 2, 'notes' => 'PRIVATE-COST-987654321']);
        $user = $this->recipient($plan->site, ['purchase-plans.view']);
        $resolver = app(SourceRegistry::class)->require(PurchasingNotifications::SENT);
        $reference = ['id' => $plan->id, 'version' => 2];
        $this->assertFalse($resolver->canView($user, $reference, [Site::factory()->create()->id]));
        $this->assertFalse($resolver->canView($user, ['id' => (string) Str::uuid(), 'version' => 2], [$plan->site_id]));
        $this->assertFalse($resolver->canView($user, ['id' => $plan->id, 'version' => 3], [$plan->site_id]));
        $this->assertFalse($resolver->canView($user, [...$reference, 'route' => 'https://attacker.test'], [$plan->site_id]));
        $description = $resolver->describe($user, $reference, [$plan->site_id]);
        $this->assertSame(['title', 'body', 'route'], array_keys($description));
        $this->assertStringNotContainsString('PRIVATE-COST-987654321', json_encode($description, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('<', $description['body']);
        $user->load('sites', 'roles.permissions');
        $user->sites()->detach();
        $this->assertFalse($resolver->canView($user, $reference, [$plan->site_id]));
        $this->expectException(AuthorizationException::class);
        $resolver->describe($user, $reference, [$plan->site_id]);
    }

    public function test_forged_event_reference_cannot_deliver_a_real_source_from_another_site(): void
    {
        $plan = PurchasePlan::factory()->sent()->create();
        $other = Site::factory()->create();
        $user = $this->recipient($other, ['purchase-plans.view']);
        $event = DB::transaction(fn () => app(RecordNotificationEvent::class)->record(hash('sha256', 'forged-site'), PurchasingNotifications::SENT,
            'purchase', ['id' => $plan->id, 'version' => 1], [$other->id], recipientIds: [$user->id]));
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $this->assertSame(0, NotificationInbox::count());
        $this->assertSame(0, NotificationDelivery::count());
        $this->assertSame('DISPATCHED', $event->fresh()->status);
    }

    private function recipient(Site $site, array $permissions, bool $active = true, bool $notifications = true): User
    {
        $user = User::factory()->create(['is_active' => $active]);
        $role = Role::factory()->create();
        foreach ([...($notifications ? ['notifications.view'] : []), ...$permissions] as $code) {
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
            ['fid' => 'purchasing-notification-'.Str::random(32), 'platform' => 'android', 'permission_status' => 'authorized']);
    }
}
