<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\PaymentReceipt;
use App\Models\Permission;
use App\Models\RefundObligation;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Gateways\FakePushGateway;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Notifications\RefundNotifications;
use App\Modules\Payments\Refunds\Notifications\RefundSourceResolver;
use App\Modules\Sales\Actions\PostSale;
use App\Providers\PaymentsServiceProvider;
use App\Support\Commands\CommandContext;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

/** Actual B08/B14/B15/B16 commands, typed source proof and transactional outbox; no delivery network. */
class NotificationsTest extends RefundsCommandTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(PushGateway::class, new FakePushGateway);
    }

    public function test_refund_types_register_only_in_full_and_core_resolution_causes_no_financial_sql(): void
    {
        foreach ([RefundNotifications::REQUESTED, RefundNotifications::APPROVED, RefundNotifications::AVAILABLE] as $type) {
            $this->assertInstanceOf(RefundSourceResolver::class, app(SourceRegistry::class)->require($type));
        }
        config(['crm.schema_profile' => 'core', 'notifications.categories' => ['purchase', 'transfer', 'cost', 'stocktake', 'shift']]);
        $registry = new SourceRegistry;
        app()->instance(SourceRegistry::class, $registry);
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        (new PaymentsServiceProvider(app()))->boot();
        $this->assertFalse($this->resolver(RefundNotifications::AVAILABLE)->isActionable(['id' => (string) Str::uuid(), 'version' => 1]));
        $this->assertSame([], $queries);
        $this->assertNotContains('finance', config('notifications.categories'));
        $this->assertNull($registry->find(RefundNotifications::AVAILABLE));
    }

    public function test_auto_registered_request_notifies_current_site_approvers_without_financial_payload(): void
    {
        $this->prepareCheckout();
        $admin = $this->operator(['payments.view', 'notifications.view', 'refund.approve', 'sales.view']);
        $payer = $this->operator(['payments.view', 'notifications.view', 'refund.pay']);
        $this->operator(['payments.view', 'notifications.view', 'refund.approve']);
        $this->operator(['payments.view', 'notifications.view', 'refund.approve', 'sales.view'], Site::factory()->create());
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $event = $this->event(RefundNotifications::REQUESTED, $resolution->id);
        $this->assertEqualsCanonicalizing([$this->actor->id, $admin->id], $event->recipient_ids);
        $this->assertNotContains($payer->id, $event->recipient_ids);
        $this->assertSame(['id' => $resolution->id, 'version' => 1], $event->source_ref);
        $this->assertSame('finance', $event->category);
        $this->assertSame(hash('sha256', RefundNotifications::REQUESTED.'|'.$resolution->id.'|1'), $event->event_key);
        $description = $this->resolver(RefundNotifications::REQUESTED)->describe($admin, $event->source_ref, $event->site_ids);
        $this->assertSame('/crm/return-financial-resolutions/'.$resolution->id, $description['route']);
        $this->assertStringNotContainsString('200000', json_encode([$description, $event->source_ref], JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($this->customer->id, json_encode([$description, $event->source_ref], JSON_THROW_ON_ERROR));
    }

    public function test_approval_remains_visible_to_creator_with_current_read_access_and_stops_the_request_reminder(): void
    {
        $this->prepareCheckout();
        $creator = $this->actor;
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $requested = $this->event(RefundNotifications::REQUESTED, $resolution->id);
        $admin = $this->operator(['payments.view', 'notifications.view', 'refund.approve', 'sales.view', 'customers.view']);
        $this->revoke($creator, 'refund.approve');
        $this->actor = $admin;
        $this->approveReturn($this->returnApprovalInput($resolution));
        $event = $this->event(RefundNotifications::APPROVED, $resolution->id);
        $this->assertEqualsCanonicalizing([$creator->id, $admin->id], $event->recipient_ids);
        $this->assertSame(2, $event->source_ref['version']);
        $this->assertFalse($this->resolver(RefundNotifications::REQUESTED)->isActionable($requested->source_ref));
        $this->assertTrue($this->resolver(RefundNotifications::APPROVED)->canView($creator, $event->source_ref, $event->site_ids));
        $this->revoke($creator, 'payments.view');
        $this->assertFalse($this->resolver(RefundNotifications::APPROVED)->canView($creator, $event->source_ref, $event->site_ids));
    }

    public function test_available_identity_remains_creation_version_after_reservation_and_replay_preserves_recipients(): void
    {
        $this->prepareCheckout();
        $payer = $this->operator(['payments.view', 'notifications.view', 'refund.pay']);
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $input = $this->returnApprovalInput($resolution);
        $result = $this->approveReturn($input);
        $obligation = RefundObligation::query()->whereKey($result['refund_obligation_id'])->firstOrFail();
        $event = $this->event(RefundNotifications::AVAILABLE, $obligation->id);
        $this->assertContains($payer->id, $event->recipient_ids);
        $late = $this->operator(['payments.view', 'notifications.view', 'refund.pay']);
        $this->assertRefundResult($result, app(ApproveReturnResolution::class)->handle($this->actor, 'refund-approval', $input));
        $this->assertSame($event->recipient_ids, $event->fresh()->recipient_ids);
        $this->assertNotContains($late->id, $event->fresh()->recipient_ids);
        $this->createIntent($obligation, '125000');
        $this->assertSame(2, $obligation->fresh()->version);
        $this->assertSame(['id' => $obligation->id, 'version' => 1], $event->source_ref);
        $this->assertTrue($this->resolver(RefundNotifications::AVAILABLE)->canView($payer, $event->source_ref, $event->site_ids));
        $this->assertFalse($this->resolver(RefundNotifications::AVAILABLE)->isActionable($event->source_ref));
        $this->assertSame(1, NotificationEvent::query()->where('type', RefundNotifications::AVAILABLE)->count());
    }

    public function test_b15_positive_obligation_produces_the_same_typed_available_event_without_rewriting_b15_history(): void
    {
        $this->prepareCheckout();
        $result = app(PostSale::class)->handle($this->actor, 'notification-retail-sale', $this->confirmCheckout($this->checkoutInput('400000', 'RETAIL')));
        $receipt = PaymentReceipt::query()->whereKey($result['receipt_id'])->firstOrFail();
        $correction = $this->createCorrection([...$this->correctionAmountInput($receipt, '500000'), 'recipient_reference' => 'Người nhận đã xác minh.']);
        $this->approveCorrection($correction);
        $obligation = RefundObligation::query()->sole();
        $event = $this->event(RefundNotifications::AVAILABLE, $obligation->id);
        $this->assertSame(['id' => $obligation->id, 'version' => 1], $event->source_ref);
        $this->assertSame('CORRECTION', $obligation->source_type);
        $this->assertTrue($this->resolver(RefundNotifications::AVAILABLE)->isDeliverable($event->source_ref));
        $this->assertCommandResultSame($this->effectiveReceipt($receipt)->manifest(), $correction->fresh()->after_manifest);
    }

    public function test_revoked_site_or_payment_right_blocks_dispatch_and_wrong_reference_never_resolves(): void
    {
        $this->prepareCheckout();
        $payer = $this->operator(['payments.view', 'notifications.view', 'refund.pay']);
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $result = $this->approveReturn($this->returnApprovalInput($resolution));
        $event = $this->event(RefundNotifications::AVAILABLE, $result['refund_obligation_id']);
        $resolver = $this->resolver(RefundNotifications::AVAILABLE);
        foreach ([['id' => $result['refund_obligation_id'], 'version' => '1'],
            ['id' => $result['refund_obligation_id'], 'version' => 2], [...$event->source_ref, 'amount' => '125000']] as $invalid) {
            $this->assertFalse($resolver->isDeliverable($invalid));
        }
        $this->assertFalse($resolver->canView($payer, $event->source_ref, [Site::factory()->create()->id]));
        $this->revoke($payer, 'refund.pay');
        $this->assertFalse($resolver->canView($payer, $event->source_ref, $event->site_ids));
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $this->assertFalse(NotificationInbox::query()->where('event_id', $event->id)->where('user_id', $payer->id)->exists());
    }

    public function test_available_insert_fault_rolls_back_real_approval_money_history_and_outbox_then_same_key_can_retry(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $input = $this->returnApprovalInput($resolution);
        $preview = app(PreviewReturnResolution::class)->handle($this->actor, $input);
        $post = [...$input, 'preview_token' => $preview['preview_token']];
        $before = $this->rowDigests();
        $reached = false;
        DB::listen(function (QueryExecuted $query) use (&$reached): void {
            if (str_starts_with(strtolower(ltrim($query->sql)), 'insert') && str_contains($query->sql, 'notification_events')
                && in_array(RefundNotifications::AVAILABLE, $query->bindings, true)) {
                $reached = true;
                $this->assertSame(1, NotificationEvent::query()->where('type', RefundNotifications::APPROVED)->count());
                $this->assertSame(1, NotificationEvent::query()->where('type', RefundNotifications::AVAILABLE)->count());
                throw new RuntimeException('after-real-refund-available-insert');
            }
        });
        try {
            app(ApproveReturnResolution::class)->handle($this->actor, 'notification-rollback-approval', $post);
            $this->fail('The actual notification insert must encounter the fault.');
        } catch (RuntimeException $error) {
            $this->assertSame('after-real-refund-available-insert', $error->getMessage());
        } finally {
            Event::forget(QueryExecuted::class);
        }
        $this->assertTrue($reached);
        $this->assertSame($before, $this->rowDigests());
        app(ApproveReturnResolution::class)->handle($this->actor, 'notification-rollback-approval', $post);
        $this->assertSame(1, NotificationEvent::query()->where('type', RefundNotifications::APPROVED)->count());
        $this->assertSame(1, NotificationEvent::query()->where('type', RefundNotifications::AVAILABLE)->count());
    }

    public function test_producer_requires_its_owning_real_transaction(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $this->expectException(LogicException::class);
        app(RefundNotifications::class)->requested($resolution, new CommandContext($this->actor->id,
            RefundCommandResult::REGISTER, 'invalid-outside-owning-transaction', $this->site->id));
    }

    /** @param list<string> $permissions */
    private function operator(array $permissions, ?Site $site = null): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $ids = Permission::query()->whereIn('code', $permissions)->pluck('id');
        $this->assertCount(count($permissions), $ids);
        $role->permissions()->sync($ids);
        $user->roles()->attach($role);
        $user->sites()->attach($site ?? $this->site);

        return $user;
    }

    private function revoke(User $user, string $permission): void
    {
        $user->roles()->sole()->permissions()->detach(Permission::query()->where('code', $permission)->sole());
    }

    private function event(string $type, string $id): NotificationEvent
    {
        return NotificationEvent::query()->where('type', $type)->where('source_ref->id', $id)->sole();
    }

    private function resolver(string $type): RefundSourceResolver
    {
        return new RefundSourceResolver($type, app(Access::class));
    }
}
