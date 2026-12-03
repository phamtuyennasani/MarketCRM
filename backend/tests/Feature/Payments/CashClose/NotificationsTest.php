<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\AuditLog;
use App\Models\CashSource;
use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\Permission;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Payments\CashClose\Actions\AcknowledgeCashDispute;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\ResolveCashHandover;
use App\Modules\Payments\CashClose\Notifications\CashHandoverNotifications;
use App\Modules\Payments\CashClose\Notifications\CashHandoverSourceResolver;
use RuntimeException;

final class NotificationsTest extends CashCloseApiTestCase
{
    public function test_real_sent_and_received_outbox_events_have_immutable_identity_and_current_scoped_access(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover', 'notifications.view']);
        $unrelated = $this->cashActor(['cash.handover', 'notifications.view']);
        [$handover, $line] = $this->sentHandover($receiver);
        $sent = NotificationEvent::query()->where('type', CashHandoverNotifications::SENT)->sole();
        $resolver = new CashHandoverSourceResolver(CashHandoverNotifications::SENT, app(Access::class));
        $this->assertTrue($resolver->canView($receiver, $sent->source_ref, $sent->site_ids));
        $this->assertFalse($resolver->canView($unrelated, $sent->source_ref, $sent->site_ids));
        $this->assertSame(['id' => $handover->id, 'version' => $handover->version], $sent->source_ref);
        $input = ['handover_line_id' => $line->id, 'expected_version' => 1, 'actual_amount' => '400000', 'evidence_note' => 'Thực nhận400000 đã kiểm đếm.'];
        app(ReceiveCashHandover::class)->handle($receiver, 'notification-real-receive', $input);
        $before = $this->rowDigests();
        app(ReceiveCashHandover::class)->handle($receiver, 'notification-real-receive', $input);
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(1, NotificationEvent::query()->where('type', CashHandoverNotifications::RECEIVED)->count());
        $this->assertTrue($resolver->canView($receiver, $sent->source_ref, $sent->site_ids));
        $receiver->sites()->detach();
        $this->assertFalse($resolver->canView($receiver, $sent->source_ref, $sent->site_ids));
    }

    public function test_dispute_and_resolved_events_prove_typed_immutable_documents_and_emit_generic_no_money_messages(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover', 'notifications.view']);
        [$handover, $line] = $this->sentHandover($receiver);
        $sourcesBefore = CashSource::query()->count();
        app(AcknowledgeCashDispute::class)->handle($receiver, 'notification-dispute', ['handover_line_id' => $line->id,
            'expected_version' => 1, 'amount' => '500000', 'reason' => 'Tiền chưa được giao đủ.', 'evidence_note' => 'Đã đối chiếu hai bên.']);
        app(ResolveCashHandover::class)->handle($this->actor, 'notification-resolve', ['handover_line_id' => $line->id,
            'expected_version' => 2, 'amount' => '500000', 'reason' => 'Xác nhận trách nhiệm phần chưa giao.',
            'evidence_note' => 'Biên bản đã ký đối chiếu.', 'responsible_user_id' => $this->actor->id]);
        foreach ([CashHandoverNotifications::DISCREPANCY, CashHandoverNotifications::RESOLVED] as $type) {
            $event = NotificationEvent::query()->where('type', $type)->sole();
            $resolver = new CashHandoverSourceResolver($type, app(Access::class));
            $this->assertTrue($resolver->canView($receiver, $event->source_ref, $event->site_ids));
            $description = $resolver->describe($receiver, $event->source_ref, $event->site_ids);
            $this->assertSame('/crm/cash-handovers/'.$handover->id, $description['route']);
            $this->assertStringNotContainsString('500000', json_encode($description, JSON_THROW_ON_ERROR));
            $this->assertFalse($resolver->canView($receiver, [...$event->source_ref, 'version' => 2], $event->site_ids));
        }
        $this->assertSame($sourcesBefore, CashSource::query()->count());
    }

    public function test_failure_after_real_outbox_insert_rolls_back_receipt_source_claim_projection_and_notification_together(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover', 'notifications.view']);
        [, $line] = $this->sentHandover($receiver);
        $before = $this->rowDigests();
        $fired = false;
        AuditLog::created(function (AuditLog $audit) use (&$fired): void {
            if ($audit->getAttribute('operation') === 'cash.handovers.receive') {
                $this->assertSame(1, NotificationEvent::query()->where('type', CashHandoverNotifications::RECEIVED)->count());
                $fired = true;
                throw new RuntimeException('Injected failure after actual handover outbox insert.');
            }
        });
        $input = ['handover_line_id' => $line->id, 'expected_version' => 1, 'actual_amount' => '400000', 'evidence_note' => 'Đã thực nhận và đếm400000 đồng.'];
        try {
            app(ReceiveCashHandover::class)->handle($receiver, 'notification-rollback', $input);
            $this->fail('The real audit boundary must throw.');
        } catch (RuntimeException $error) {
            $this->assertSame('Injected failure after actual handover outbox insert.', $error->getMessage());
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertTrue($fired);
        $this->assertSame($before, $this->rowDigests());
        app(ReceiveCashHandover::class)->handle($receiver, 'notification-rollback', $input);
        $this->assertSame(1, NotificationEvent::query()->where('type', CashHandoverNotifications::RECEIVED)->count());
    }

    public function test_dispatch_rechecks_current_rights_and_does_not_expand_immutable_transition_recipients(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover', 'notifications.view']);
        $this->sentHandover($receiver);
        $event = NotificationEvent::query()->where('type', CashHandoverNotifications::SENT)->sole();
        $this->assertContains($receiver->id, $event->recipient_ids);
        $this->assertContains($this->actor->id, $event->recipient_ids);
        $lateManager = $this->cashActor(['cash.view', 'cash.handover.resolve', 'notifications.view']);
        $this->assertNotContains($lateManager->id, $event->recipient_ids);
        $receiver->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'cash.handover')->sole()->id);
        $this->assertTrue(app(DispatchNotificationEvent::class)->dispatch($event->id));
        $this->assertSame('DISPATCHED', $event->fresh()->status);
        $this->assertTrue(NotificationInbox::query()->where('event_id', $event->id)->where('user_id', $this->actor->id)->exists());
        $this->assertFalse(NotificationInbox::query()->where('event_id', $event->id)->where('user_id', $receiver->id)->exists());
        $this->assertFalse(NotificationInbox::query()->where('event_id', $event->id)->where('user_id', $lateManager->id)->exists());
        $this->assertSame($event->recipient_ids, $event->fresh()->recipient_ids);
    }
}
