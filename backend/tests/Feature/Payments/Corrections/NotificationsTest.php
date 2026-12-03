<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\PaymentReceipt;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\SettlementCorrection;
use App\Models\SettlementCorrectionPosting;
use App\Models\SettlementCorrectionRoot;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Gateways\FakePushGateway;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Notifications\NotificationInboxService;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Payments\Corrections\Notifications\CorrectionNotifications;
use App\Modules\Payments\Corrections\Notifications\CorrectionSourceResolver;
use App\Providers\PaymentsServiceProvider;
use App\Support\Clock\Clock;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Payments\Checkout\CheckoutCommandTestCase;

/** Physical correction workflow fixtures only; these tests do not prove the future correction actions. */
final class NotificationsTest extends CheckoutCommandTestCase
{
    private PaymentReceipt $receipt;

    private User $requester;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(PushGateway::class, new FakePushGateway);
    }

    public function test_finance_sources_register_only_for_full_and_core_resolves_without_financial_sql(): void
    {
        $this->assertContains('finance', config('notifications.categories'));
        foreach ([CorrectionNotifications::REQUESTED, CorrectionNotifications::POSTED, CorrectionNotifications::REJECTED] as $type) {
            $this->assertInstanceOf(CorrectionSourceResolver::class, app(SourceRegistry::class)->require($type));
        }
        config(['crm.schema_profile' => 'core', 'notifications.categories' => ['purchase', 'transfer', 'cost', 'stocktake', 'shift']]);
        $registry = new SourceRegistry;
        app()->instance(SourceRegistry::class, $registry);
        $sql = [];
        DB::listen(function (QueryExecuted $query) use (&$sql): void {
            $sql[] = $query->sql;
        });
        (new PaymentsServiceProvider(app()))->boot();
        $resolver = new CorrectionSourceResolver(CorrectionNotifications::REQUESTED, app(Access::class));
        $this->assertFalse($resolver->isActionable(['id' => (string) Str::uuid(), 'version' => 1]));
        $this->assertSame([], $sql);
        $this->assertNotContains('finance', config('notifications.categories'));
        $this->assertNull($registry->find(CorrectionNotifications::REQUESTED));
    }

    public function test_requested_snapshots_only_current_approvers_and_dedup_does_not_add_later_recipients(): void
    {
        $this->fixture();
        $this->operator(['payments.view', 'notifications.view']);
        $this->operator(['payments.correct', 'notifications.view']);
        $this->operator(['payments.view', 'payments.correct']);
        $this->operator(['payments.view', 'notifications.view', 'refund.approve']);
        $this->operator(['payments.view', 'payments.correct', 'notifications.view'], Site::factory()->create());
        $source = $this->pending();
        $event = $this->event(CorrectionNotifications::REQUESTED, $source);
        $this->assertEqualsCanonicalizing([$this->actor->id, $this->requester->id, $this->admin->id], $event->recipient_ids);
        $this->assertSame(['id' => $source->id, 'version' => 1], $event->source_ref);
        $this->assertSame('finance', $event->category);
        $this->assertSame(hash('sha256', CorrectionNotifications::REQUESTED.'|'.$source->id.'|1'), $event->event_key);
        $late = $this->operator(['payments.view', 'payments.correct', 'notifications.view']);
        $again = DB::transaction(fn () => app(CorrectionNotifications::class)->requested($source));
        $this->assertSame($event->id, $again->id);
        $this->assertSame($event->recipient_ids, $again->recipient_ids);
        $this->assertNotContains($late->id, $again->recipient_ids);
        $description = $this->resolver(CorrectionNotifications::REQUESTED)->describe($this->admin, $event->source_ref, $event->site_ids);
        $this->assertSame('/crm/settlement-corrections/'.$source->id, $description['route']);
        $this->assertStringNotContainsString('sensitive', json_encode([$event->source_ref, $description], JSON_THROW_ON_ERROR));
        $this->assertTrue($this->resolver(CorrectionNotifications::REQUESTED)->isActionable($event->source_ref));
    }

    #[DataProvider('decisions')]
    public function test_results_notify_requester_and_approvers_but_require_current_read_scope(string $decision): void
    {
        $this->fixture();
        $reader = $this->operator(['payments.view', 'notifications.view']);
        $source = $this->pending();
        $this->revoke($this->requester, 'payments.correct');
        $source = $this->decide($source, $decision);
        $type = $decision === 'POSTED' ? CorrectionNotifications::POSTED : CorrectionNotifications::REJECTED;
        $event = $this->event($type, $source);
        $resolver = $this->resolver($type);
        $this->assertEqualsCanonicalizing([$this->actor->id, $this->requester->id, $this->admin->id], $event->recipient_ids);
        $this->assertFalse($resolver->canView($reader, $event->source_ref, $event->site_ids));
        $this->assertFalse($resolver->isActionable($event->source_ref));
        $this->assertTrue($resolver->isDeliverable($event->source_ref));
        $again = DB::transaction(fn () => $decision === 'POSTED'
            ? app(CorrectionNotifications::class)->posted($source) : app(CorrectionNotifications::class)->rejected($source));
        $this->assertSame($event->id, $again->id);
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $inbox = NotificationInbox::query()->where('event_id', $event->id)->where('user_id', $this->requester->id)->sole();
        $this->assertNotEmpty(app(NotificationInboxService::class)->detail($this->requester, $inbox->id));
        $this->assertDatabaseMissing('notification_inbox', ['event_id' => $event->id, 'user_id' => $reader->id]);
        $this->revoke($this->requester, 'payments.view');
        $this->assertFalse($resolver->canView($this->requester, $event->source_ref, $event->site_ids));
        try {
            app(NotificationInboxService::class)->detail($this->requester, $inbox->id);
            $this->fail('Revoked source read must not reveal the correction.');
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
        $this->admin->sites()->detach();
        $this->assertFalse($resolver->canView($this->admin, $event->source_ref, $event->site_ids));
    }

    /** @return array<string,array{string}> */
    public static function decisions(): array
    {
        return ['approved' => ['POSTED'], 'rejected' => ['REJECTED']];
    }

    #[DataProvider('decisions')]
    public function test_result_requires_the_exact_decision_claim_owner_operation_and_document(string $decision): void
    {
        $this->fixture();
        $source = $this->decide($this->pending(), $decision);
        $id = $decision === 'POSTED' ? $source->approve_request_result_id : $source->reject_request_result_id;
        $type = $decision === 'POSTED' ? CorrectionNotifications::POSTED : CorrectionNotifications::REJECTED;
        $event = $this->event($type, $source);
        $resolver = $this->resolver($type);
        $claim = RequestResult::query()->findOrFail($id);
        foreach (['actor_user_id' => $this->requester->id, 'operation' => 'payments.settlement-corrections.create',
            'result_reference' => (string) Str::uuid()] as $field => $invalid) {
            DB::table('request_results')->where('id', $id)->update([$field => $invalid]);
            $this->assertFalse($resolver->canView($this->admin, $event->source_ref, $event->site_ids), $field);
            $this->assertFalse($resolver->isDeliverable($event->source_ref), $field);
            DB::table('request_results')->where('id', $id)->update([$field => $claim->getRawOriginal($field)]);
        }
        $this->assertTrue($resolver->isDeliverable($event->source_ref));
    }

    public function test_completed_request_history_survives_later_source_revisions_while_stale_requests_stop_reminding(): void
    {
        $this->fixture();
        $first = $this->pending();
        $stale = $this->pending();
        $first = $this->decide($first, 'POSTED');
        $requested = $this->event(CorrectionNotifications::REQUESTED, $first);
        $posted = $this->event(CorrectionNotifications::POSTED, $first);
        $requestResolver = $this->resolver(CorrectionNotifications::REQUESTED);
        $this->assertFalse($requestResolver->isActionable($requested->source_ref));
        $this->assertTrue($requestResolver->canView($this->admin, $requested->source_ref, $requested->site_ids));
        $this->assertFalse($requestResolver->isDeliverable(['id' => $stale->id, 'version' => 1]));
        $second = $this->decide($this->pending(), 'POSTED');
        $this->assertSame(2, $second->source_version);
        $this->assertSame(3, $second->result_source_version);
        $this->assertSame(2, $posted->source_ref['version']);
        $this->assertTrue($this->resolver(CorrectionNotifications::POSTED)->isDeliverable($posted->source_ref));
        $this->assertTrue($this->resolver(CorrectionNotifications::POSTED)->canView($this->admin, $posted->source_ref, $posted->site_ids));
    }

    #[DataProvider('claimCorruptions')]
    public function test_source_claim_identity_and_exact_reference_are_required_after_commit(string $field): void
    {
        $this->fixture();
        $source = $this->pending();
        $ref = ['id' => $source->id, 'version' => 1];
        $resolver = $this->resolver(CorrectionNotifications::REQUESTED);
        $this->assertTrue($resolver->canView($this->admin, $ref, [$this->site->id]));
        $value = match ($field) {
            'actor_user_id' => $this->admin->id,
            'operation' => 'payments.settlement-corrections.approve',
            'site_id' => Site::factory()->create()->id,
            'result_reference' => (string) Str::uuid(),
            default => null,
        };
        DB::table('request_results')->where('id', $source->create_request_result_id)->update([$field => $value]);
        $this->assertFalse($resolver->canView($this->admin, $ref, [$this->site->id]));
        $this->assertFalse($resolver->isActionable($ref));
    }

    /** @return array<string,array{string}> */
    public static function claimCorruptions(): array
    {
        return ['wrong actor' => ['actor_user_id'], 'wrong operation' => ['operation'], 'wrong site' => ['site_id'],
            'wrong document' => ['result_reference'], 'unfinalized claim' => ['posted_at']];
    }

    public function test_wrong_site_extra_fields_and_noninteger_transition_versions_cannot_resolve(): void
    {
        $this->fixture();
        $source = $this->pending();
        $resolver = $this->resolver(CorrectionNotifications::REQUESTED);
        $this->assertFalse($resolver->canView($this->admin, ['id' => $source->id, 'version' => 1], [Site::factory()->create()->id]));
        foreach ([['id' => $source->id, 'version' => '1'], ['id' => $source->id, 'version' => 2],
            ['id' => $source->id, 'version' => 1, 'amount' => '300000']] as $reference) {
            $this->assertFalse($resolver->isDeliverable($reference));
        }
        $this->revoke($this->admin, 'payments.correct');
        $this->assertFalse($resolver->canView($this->admin, ['id' => $source->id, 'version' => 1], [$this->site->id]));
    }

    public function test_real_outbox_insert_rolls_back_with_its_physical_workflow_and_retry_creates_one_event(): void
    {
        $this->fixture();
        $before = $this->rowDigests();
        try {
            DB::transaction(function (): void {
                $this->pending();
                $this->assertSame(1, NotificationEvent::query()->where('type', CorrectionNotifications::REQUESTED)->count());
                throw new RuntimeException('after-real-notification-insert');
            });
            $this->fail('The real inserted event must encounter the rollback fault.');
        } catch (RuntimeException $error) {
            $this->assertSame('after-real-notification-insert', $error->getMessage());
        }
        $this->assertSame($before, $this->rowDigests());
        $source = $this->pending();
        $this->assertSame(1, NotificationEvent::query()->where('type', CorrectionNotifications::REQUESTED)->count());
        $this->assertSame($source->id, $this->event(CorrectionNotifications::REQUESTED, $source)->source_ref['id']);
    }

    public function test_producer_refuses_execution_outside_a_transaction(): void
    {
        $this->fixture();
        $source = $this->pending();
        $this->expectException(LogicException::class);
        app(CorrectionNotifications::class)->requested($source);
    }

    private function fixture(): void
    {
        $this->prepareCheckout();
        $result = $this->collect('300000', 'notification-original-collection');
        $this->receipt = PaymentReceipt::query()->findOrFail($result['document_id']);
        $this->requester = $this->operator(['payments.view', 'payments.correct', 'notifications.view']);
        $this->admin = $this->operator(['payments.view', 'payments.correct', 'notifications.view']);
    }

    /** These FK-valid workflow rows deliberately do not claim action, money or chain proof. */
    private function pending(): SettlementCorrection
    {
        return DB::transaction(function (): SettlementCorrection {
            $root = SettlementCorrectionRoot::query()->firstOrCreate(['id' => $this->receipt->id], [
                'receipt_id' => $this->receipt->id, 'site_id' => $this->site->id, 'source_version' => 1,
                'latest_correction_id' => null, 'manifest_fingerprint' => hash('sha256', 'physical-notification-fixture'),
            ]);
            $claim = $this->claim('create', $this->requester);
            $source = SettlementCorrection::query()->create(['code' => 'NT-'.Str::uuid(), 'root_id' => $root->id,
                'receipt_id' => $this->receipt->id, 'site_id' => $this->site->id, 'kind' => 'AMOUNT', 'receipt_kind' => 'DEBT_COLLECTION',
                'source_version' => $root->source_version, 'previous_correction_id' => $root->latest_correction_id,
                'version' => 1, 'status' => 'PENDING_APPROVAL', 'original_shift_id' => $this->receipt->shift_id,
                'origin_period_id' => $this->receipt->business_period_id, 'original_cash_session_id' => $this->receipt->cash_session_id,
                'expected_shift_id' => $this->shift, 'requested_by' => $this->requester->id, 'requested_at' => app(Clock::class)->now(),
                'create_request_result_id' => $claim->id, 'normalized_requested_changes' => ['schema' => 1, 'kind' => 'AMOUNT'],
                'before_manifest' => ['sensitive' => 'private-evidence'], 'before_fingerprint' => hash('sha256', 'physical-notification-fixture'),
                'request_reason' => 'sensitive private evidence 999999', 'evidence_refs' => []]);
            $resolver = $this->resolver(CorrectionNotifications::REQUESTED);
            $this->assertFalse($resolver->isActionable(['id' => $source->id, 'version' => 1]), 'A pending claim cannot be delivered before commit/finalization.');
            app(CorrectionNotifications::class)->requested($source);
            $this->completeClaim($claim, $source);

            return $source;
        });
    }

    private function decide(SettlementCorrection $source, string $decision): SettlementCorrection
    {
        return DB::transaction(function () use ($source, $decision): SettlementCorrection {
            $claim = $this->claim($decision === 'POSTED' ? 'approve' : 'reject', $this->admin);
            if ($decision === 'REJECTED') {
                $source->fill(['status' => 'REJECTED', 'version' => 2, 'rejected_by' => $this->admin->id,
                    'rejected_at' => app(Clock::class)->now(), 'rejection_reason' => 'Physical notification fixture', 'reject_request_result_id' => $claim->id])->save();
                app(CorrectionNotifications::class)->rejected($source);
            } else {
                $values = ['status' => 'POSTING', 'result_source_version' => $source->source_version + 1,
                    'posting_shift_id' => $this->shift, 'posting_period_id' => $this->receipt->business_period_id,
                    'posting_cash_session_id' => $this->receipt->cash_session_id, 'after_manifest' => ['fixture' => true],
                    'posting_manifest' => ['fixture' => true], 'approved_by' => $this->admin->id, 'approved_at' => app(Clock::class)->now(),
                    'approve_request_result_id' => $claim->id, 'preview_fingerprint' => hash('sha256', 'notification-approved'), 'cash_delta' => '0'];
                foreach (['amount_tendered', 'retained', 'debt_collection'] as $name) {
                    $values[$name.'_before'] = $values[$name.'_after'] = '300000';
                }
                foreach (['change', 'current_sale', 'refund', 'paid', 'credit'] as $name) {
                    $values[$name.'_before'] = $values[$name.'_after'] = '0';
                }
                foreach (['retained', 'current_sale', 'debt_collection', 'refund'] as $name) {
                    $values[$name.'_delta'] = '0';
                }
                $source->fill($values)->save();
                $source->fill(['status' => 'POSTED', 'version' => 2, 'posted_at' => app(Clock::class)->now()])->save();
                SettlementCorrectionPosting::query()->create(['correction_id' => $source->id, 'root_id' => $source->root_id,
                    'receipt_id' => $source->receipt_id, 'site_id' => $source->site_id, 'source_version' => $source->source_version,
                    'result_source_version' => $source->result_source_version, 'posted_at' => app(Clock::class)->now()]);
                $source->root->fill(['source_version' => $source->result_source_version, 'latest_correction_id' => $source->id,
                    'manifest_fingerprint' => hash('sha256', $source->id)])->save();
                app(CorrectionNotifications::class)->posted($source);
            }
            $this->completeClaim($claim, $source);

            return $source->fresh();
        });
    }

    private function claim(string $operation, User $actor): RequestResult
    {
        return RequestResult::query()->create(['operation' => 'payments.settlement-corrections.'.$operation,
            'request_key' => 'notification-fixture-'.Str::uuid(), 'actor_user_id' => $actor->id, 'site_id' => $this->site->id,
            'payload_hash' => hash('sha256', 'physical-notification-fixture')]);
    }

    private function completeClaim(RequestResult $claim, SettlementCorrection $source): void
    {
        $claim->fill(['result_reference' => $source->id, 'result_payload' => ['document_id' => $source->id, 'site_id' => $source->site_id,
            'status' => $source->status, 'version' => $source->version], 'posted_at' => app(Clock::class)->now()])->save();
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

    private function event(string $type, SettlementCorrection $source): NotificationEvent
    {
        return NotificationEvent::query()->where('type', $type)->where('source_ref->id', $source->id)->sole();
    }

    private function resolver(string $type): CorrectionSourceResolver
    {
        return new CorrectionSourceResolver($type, app(Access::class));
    }
}
