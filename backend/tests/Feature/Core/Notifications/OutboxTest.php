<?php

namespace Tests\Feature\Core\Notifications;

use App\Models\NotificationDelivery;
use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\PushInstallation;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use App\Modules\Notifications\Actions\RecoverNotificationOutbox;
use App\Modules\Notifications\Actions\SendPushDelivery;
use App\Modules\Notifications\Gateways\PushFailure;
use App\Modules\Notifications\Jobs\ProcessNotificationEventJob;
use App\Modules\Notifications\Jobs\SendPushDeliveryJob;
use App\Modules\Notifications\NotificationInboxService;
use App\Modules\Notifications\NotificationPreferences;
use DateTimeImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Tests\Support\Notifications\NotificationTestCase;

class OutboxTest extends NotificationTestCase
{
    public function test_notification_audit_dates_use_datetime_with_six_digit_precision(): void
    {
        foreach (['push_installations', 'notification_events', 'notification_deliveries', 'notification_preferences'] as $table) {
            foreach (['created_at', 'updated_at'] as $column) {
                $definition = DB::selectOne('SELECT DATA_TYPE AS type, DATETIME_PRECISION AS precision_value FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
                $this->assertNotNull($definition, "$table.$column is required");
                $this->assertSame('datetime', $definition->type, "$table.$column must not depend on TIMESTAMP conversion or range");
                $this->assertSame(6, (int) $definition->precision_value);
            }
        }
    }

    public function test_record_requires_business_transaction(): void
    {
        $this->expectException(LogicException::class);
        app(RecordNotificationEvent::class)->record(hash('sha256', $this->runId), 'fixture.notification', 'purchase', ['id' => 'source', 'version' => 1], [$this->site->id]);
    }

    public function test_enabled_dispatch_waits_for_commit_and_jobs_process_the_outbox_and_push(): void
    {
        config(['notifications.dispatch_after_commit' => true, 'notifications.broadcast_realtime' => false]);
        Bus::fake([ProcessNotificationEventJob::class, SendPushDeliveryJob::class]);
        $this->install();

        try {
            DB::transaction(function (): void {
                $this->record('queued-rollback');
                Bus::assertNothingDispatched();
                throw new RuntimeException('business rollback');
            });
        } catch (RuntimeException $error) {
            $this->assertSame('business rollback', $error->getMessage());
        }
        Bus::assertNothingDispatched();
        $this->assertFalse(NotificationEvent::query()->where('event_key', hash('sha256', $this->runId.'queued-rollback'))->exists());

        $event = DB::transaction(function (): NotificationEvent {
            $event = $this->record('queued-commit');
            Bus::assertNothingDispatched();

            return $event;
        });
        Bus::assertDispatchedTimes(ProcessNotificationEventJob::class, 1);
        $process = Bus::dispatched(ProcessNotificationEventJob::class)->sole();
        $this->assertSame($event->id, $process->eventId);
        $this->assertTrue($process->afterCommit);
        $this->assertSame('PENDING', $event->fresh()->status);
        $this->assertSame(0, NotificationInbox::query()->where('event_id', $event->id)->count());

        $process->handle(app(DispatchNotificationEvent::class));
        Bus::assertDispatchedTimes(SendPushDeliveryJob::class, 1);
        $push = Bus::dispatched(SendPushDeliveryJob::class)->sole();
        $this->assertTrue($push->afterCommit);
        $push->handle(app(SendPushDelivery::class));
        $this->assertSame('DISPATCHED', $event->fresh()->status);
        $this->assertSame('PROVIDER_ACCEPTED', NotificationDelivery::query()->findOrFail($push->deliveryId)->status);
        $this->assertCount(1, $this->gateway->sent);
    }

    public function test_enqueue_failure_after_commit_preserves_success_and_scheduler_recovery(): void
    {
        config(['notifications.dispatch_after_commit' => true, 'notifications.broadcast_realtime' => false]);
        $this->install();
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('queue unavailable'));
        Log::spy();

        $event = $this->record('queue-unavailable');

        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame('PENDING', $event->fresh()->status);
        Log::shouldHaveReceived('warning')->once()->with('notification.outbox.enqueue_failed', [
            'event_id' => $event->id,
            'error_code' => 'RuntimeException',
        ]);
        $counts = app(RecoverNotificationOutbox::class)->run();
        $this->assertSame(['events' => 1, 'deliveries' => 1, 'errors' => 0], $counts);
        $this->assertSame('DISPATCHED', $event->fresh()->status);
        $this->assertCount(1, $this->gateway->sent);
    }

    public function test_rollback_has_no_outbox_and_same_committed_key_is_idempotent(): void
    {
        try {
            DB::transaction(function (): void {
                app(RecordNotificationEvent::class)->record(hash('sha256', $this->runId.'rollback'), 'fixture.notification', 'purchase', ['id' => 'source', 'version' => 1], [$this->site->id]);
                throw new RuntimeException('business rollback');
            });
        } catch (RuntimeException) {
        }
        $this->assertFalse(NotificationEvent::query()->where('event_key', hash('sha256', $this->runId.'rollback'))->exists());
        $first = $this->record();
        $again = $this->record();
        $this->assertSame($first->id, $again->id);
        $this->expectException(LogicException::class);
        DB::transaction(fn () => app(RecordNotificationEvent::class)->record($first->event_key, 'fixture.notification', 'purchase', ['id' => 'different-source', 'version' => 1], [$this->site->id]));
    }

    public function test_recovery_creates_expired_inbox_history_but_never_late_push(): void
    {
        $this->install();
        $event = $this->record(expires: $this->clock->now()->modify('-1 second'));
        $counts = app(RecoverNotificationOutbox::class)->run();
        $this->assertSame(1, $counts['events']);
        $this->assertSame('DISPATCHED', $event->fresh()->status);
        $this->assertSame(1, NotificationInbox::query()->where('event_id', $event->id)->count());
        $this->assertSame(0, NotificationDelivery::query()->count());
        $this->assertSame([], $this->gateway->sent);
    }

    public function test_explicit_expiry_preserves_utc_instant_and_microseconds_from_another_timezone(): void
    {
        $before = [DB::table('audit_logs')->count(), DB::table('request_results')->count()];
        $this->install();
        $expires = new DateTimeImmutable('2026-12-02T09:15:30.987654+07:00');
        $event = $this->record(expires: $expires);
        $this->assertSame('2026-12-02 02:15:30.987654', $event->fresh()->expires_at->format('Y-m-d H:i:s.u'));
        $this->assertSame($expires->format('U.u'), $event->fresh()->expires_at->format('U.u'));
        $this->clock->advance('+2 hours 16 minutes');
        app(RecoverNotificationOutbox::class)->run();
        $this->assertSame(1, NotificationInbox::query()->where('event_id', $event->id)->count());
        $this->assertSame([], $this->gateway->sent);
        $this->assertSame($before, [DB::table('audit_logs')->count(), DB::table('request_results')->count()]);
    }

    public function test_repeated_dispatch_does_not_allocate_another_inbox_sequence_or_delivery(): void
    {
        $this->install();
        $event = $this->dispatch();
        $this->assertFalse(app(DispatchNotificationEvent::class)->dispatch($event->id));
        $this->assertSame(1, NotificationInbox::query()->where('event_id', $event->id)->count());
        $this->assertSame(1, NotificationDelivery::query()->count());
        $this->assertSame(1, (int) DB::table('notification_cursors')->where('user_id', $this->actor->id)->value('last_sequence'));
    }

    public function test_resolved_source_preserves_history_without_delivery(): void
    {
        $this->install();
        $this->resolver->actionable = false;
        $this->dispatch();
        $this->assertNotNull(NotificationInbox::query()->firstOrFail()->resolved_at);
        $this->assertSame(0, NotificationDelivery::query()->count());
    }

    public function test_completed_result_can_be_resolved_and_deliverable_without_marking_it_read(): void
    {
        $this->install();
        $this->resolver->actionable = false;
        $this->resolver->deliverable = true;
        $event = $this->dispatch();
        $inbox = NotificationInbox::query()->where('event_id', $event->id)->sole();
        $delivery = NotificationDelivery::query()->where('inbox_id', $inbox->id)->sole();
        $this->assertNotNull($inbox->resolved_at);
        $this->assertTrue(app(SendPushDelivery::class)->send($delivery->id));
        $this->assertSame('PROVIDER_ACCEPTED', $delivery->fresh()->status);
        $this->assertNull($inbox->fresh()->read_at);
        $this->assertCount(1, $this->gateway->sent);
    }

    public function test_delivery_rechecks_event_validity_after_dispatch_even_if_actionable_state_is_unchanged(): void
    {
        $this->install();
        $this->resolver->actionable = false;
        $this->resolver->deliverable = true;
        $this->dispatch();
        $delivery = NotificationDelivery::sole();
        $this->resolver->deliverable = false;
        $this->assertFalse(app(SendPushDelivery::class)->send($delivery->id));
        $this->assertSame('CANCELLED', $delivery->fresh()->status);
        $this->assertSame('SOURCE_RESOLVED', $delivery->fresh()->error_code);
        $this->assertSame([], $this->gateway->sent);
    }

    public function test_provider_acceptance_is_outside_transaction_has_generic_payload_and_never_marks_read(): void
    {
        $this->install();
        $this->dispatch();
        $this->gateway->beforeSend = function (): void {
            $this->assertSame(0, DB::transactionLevel());
        };
        $delivery = NotificationDelivery::query()->firstOrFail();
        $this->assertTrue(app(SendPushDelivery::class)->send($delivery->id));
        $this->assertSame('PROVIDER_ACCEPTED', $delivery->fresh()->status);
        $this->assertNotEmpty($delivery->fresh()->provider_message_id);
        $inbox = NotificationInbox::query()->firstOrFail();
        $this->assertNull($inbox->read_at);
        $payload = $this->gateway->sent[0]['payload'];
        $this->assertSame(['notification', 'data'], array_keys($payload));
        $this->assertSame(['title' => 'MarketCRM', 'body' => 'Bạn có thông báo mới'], $payload['notification']);
        $this->assertSame(['notification_id', 'link_token'], array_keys($payload['data']));
        $this->assertSame($inbox->id, $payload['data']['notification_id']);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/D', $payload['data']['link_token']);
        $this->assertFalse(app(SendPushDelivery::class)->send($delivery->id));
        $this->assertCount(1, $this->gateway->sent);
    }

    public function test_429_retry_after_5xx_and_timeout_retry_then_accept_without_duplicate_inbox(): void
    {
        $this->install();
        $this->dispatch();
        $delivery = NotificationDelivery::query()->firstOrFail();
        $this->gateway->outcomes = [new PushFailure('RATE_LIMITED', 429, 90), new PushFailure('UNAVAILABLE', 503), new PushFailure('TIMEOUT'), 'provider-ok'];
        app(SendPushDelivery::class)->send($delivery->id);
        $this->assertSame('RETRY', $delivery->fresh()->status);
        $this->assertGreaterThanOrEqual($this->clock->now()->modify('+90 seconds'), $delivery->fresh()->next_attempt_at);
        $this->assertFalse(app(SendPushDelivery::class)->send($delivery->id));
        foreach (range(1, 3) as $attempt) {
            $this->clock->advance('+2 hours');
            app(RecoverNotificationOutbox::class)->run();
        }
        $this->assertSame('PROVIDER_ACCEPTED', $delivery->fresh()->status);
        $this->assertSame(4, $delivery->fresh()->attempts);
        $this->assertSame(1, NotificationInbox::query()->count());
        $this->assertNull(NotificationInbox::query()->firstOrFail()->read_at);
    }

    public function test_retry_stops_at_ten_attempts(): void
    {
        $this->install();
        $this->dispatch();
        $delivery = NotificationDelivery::query()->firstOrFail();
        $this->gateway->outcomes = array_fill(0, 10, new PushFailure('UNAVAILABLE', 503));
        for ($i = 0; $i < 11; $i++) {
            app(RecoverNotificationOutbox::class)->run();
            $this->clock->advance('+1 hour');
        }
        $this->assertSame(10, $delivery->fresh()->attempts);
        $this->assertSame('FAILED', $delivery->fresh()->status);
        $this->assertCount(10, $this->gateway->sent);
    }

    public function test_unregistered_revokes_address_but_payload_invalid_argument_does_not(): void
    {
        $installation = $this->install();
        $this->dispatch();
        $delivery = NotificationDelivery::query()->firstOrFail();
        $this->gateway->outcomes = [new PushFailure('INVALID_ARGUMENT', 400)];
        app(SendPushDelivery::class)->send($delivery->id);
        $this->assertSame('FAILED', $delivery->fresh()->status);
        $this->assertNull(PushInstallation::query()->findOrFail($installation['installation_id'])->revoked_at);
        $this->dispatch('second');
        $second = NotificationDelivery::query()->where('id', '!=', $delivery->id)->firstOrFail();
        $this->gateway->outcomes = [new PushFailure('UNREGISTERED', 404)];
        app(SendPushDelivery::class)->send($second->id);
        $this->assertNotNull(PushInstallation::query()->findOrFail($installation['installation_id'])->revoked_at);
        $this->assertNull(NotificationInbox::query()->firstOrFail()->read_at);
    }

    public function test_explicit_invalid_address_argument_revokes_installation(): void
    {
        $installation = $this->install();
        $this->dispatch();
        $this->gateway->outcomes = [new PushFailure('INVALID_ARGUMENT', 400, invalidAddress: true)];
        app(RecoverNotificationOutbox::class)->run();
        $this->assertNotNull(PushInstallation::query()->findOrFail($installation['installation_id'])->revoked_at);
    }

    public function test_stale_provider_error_cannot_revoke_address_or_cancel_a_new_delivery_lease(): void
    {
        $installation = $this->install();
        $this->dispatch();
        $delivery = NotificationDelivery::query()->firstOrFail();
        $newLease = (string) Str::uuid();
        $this->gateway->beforeSend = function () use ($delivery, $newLease): void {
            NotificationDelivery::query()->whereKey($delivery->id)->update(['status' => 'SENDING', 'lease_token' => $newLease]);
        };
        $this->gateway->outcomes = [new PushFailure('UNREGISTERED', 404)];
        app(SendPushDelivery::class)->send($delivery->id);
        $this->assertNull(PushInstallation::query()->findOrFail($installation['installation_id'])->revoked_at);
        $this->assertSame(1, PushInstallation::query()->findOrFail($installation['installation_id'])->binding_version);
        $this->assertSame('SENDING', $delivery->fresh()->status);
        $this->assertSame($newLease, $delivery->fresh()->lease_token);
        $this->assertNull($delivery->fresh()->error_code);
    }

    public function test_configuration_failure_pauses_until_explicit_operator_recovery(): void
    {
        $this->install();
        $this->dispatch();
        $delivery = NotificationDelivery::query()->firstOrFail();
        $this->gateway->outcomes = [new PushFailure('UNAUTHENTICATED', 401)];
        $recovery = app(RecoverNotificationOutbox::class);
        $recovery->run();
        $this->assertSame('CONFIGURATION_ERROR', $delivery->fresh()->status);
        $recovery->run();
        $this->assertCount(1, $this->gateway->sent);
        $this->assertSame(1, $recovery->retryConfigurationFailures());
        $recovery->run();
        $this->assertSame('PROVIDER_ACCEPTED', $delivery->fresh()->status);
    }

    public function test_lost_response_leaves_lease_then_recovery_can_repeat_push_but_not_inbox(): void
    {
        $this->install();
        $this->dispatch();
        $delivery = NotificationDelivery::query()->firstOrFail();
        $this->gateway->outcomes = [new RuntimeException('process lost response after provider acceptance')];
        try {
            app(SendPushDelivery::class)->send($delivery->id);
            $this->fail('The simulated connection loss must escape.');
        } catch (RuntimeException $exception) {
            $this->assertSame('process lost response after provider acceptance', $exception->getMessage());
        }
        $this->assertSame('SENDING', $delivery->fresh()->status);
        $this->assertFalse(app(SendPushDelivery::class)->send($delivery->id));
        $this->clock->advance('+3 minutes');
        app(RecoverNotificationOutbox::class)->run();
        $this->assertSame('PROVIDER_ACCEPTED', $delivery->fresh()->status);
        $this->assertSame(2, $delivery->fresh()->attempts);
        $this->assertCount(2, $this->gateway->sent);
        $this->assertSame(1, NotificationInbox::query()->count());
    }

    public function test_current_source_permission_preference_and_site_rights_are_checked_before_sending(): void
    {
        $this->install();
        $this->dispatch();
        $first = NotificationDelivery::query()->firstOrFail();
        $this->actor->sites()->attach($this->otherSite());
        $this->actor->sites()->detach($this->site);
        app(SendPushDelivery::class)->send($first->id);
        $this->assertSame('CANCELLED', $first->fresh()->status);
        $this->assertSame(0, app(NotificationInboxService::class)->unreadCount($this->actor));
        $this->actor->sites()->attach($this->site);
        $this->dispatch('pref');
        $second = NotificationDelivery::query()->where('id', '!=', $first->id)->firstOrFail();
        app(NotificationPreferences::class)->update($this->actor, ['purchase' => false]);
        app(SendPushDelivery::class)->send($second->id);
        $this->assertSame('PREFERENCE_DISABLED', $second->fresh()->error_code);
        $this->assertSame(2, app(NotificationInboxService::class)->unreadCount($this->actor));
        $this->assertSame([], $this->gateway->sent);
    }
}
