<?php

declare(strict_types=1);

namespace App\Modules\Payments\Notifications;

use App\Models\NotificationEvent;
use App\Models\PaymentReceipt;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Emits a notification event inside the owning financial transaction whenever a
 * payment receipt (checkout cash receipt or standalone debt collection receipt)
 * is posted for a site, notifying active site managers/supervisors.
 */
final class PaymentReceiptNotifications
{
    public const string POSTED = 'payment-receipt.posted';

    public function __construct(private RecordNotificationEvent $events) {}

    public function posted(PaymentReceipt $receipt): NotificationEvent
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Payment receipt notifications must share the financial transaction.');
        }
        $current = PaymentReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
        if ($current->status !== 'POSTED' || $current->cash_event_id === null) {
            throw new LogicException('Payment receipt notification requires a posted receipt.');
        }

        $key = hash('sha256', self::POSTED.'|'.$current->id.'|1');
        $existing = NotificationEvent::query()->where('event_key', $key)->first();
        $recipients = $existing?->getAttribute('recipient_ids');
        if ($existing !== null && ! is_array($recipients)) {
            throw new LogicException('Payment receipt notification recipients must remain a decoded snapshot.');
        }

        return $this->events->record(
            $key,
            self::POSTED,
            'finance',
            ['id' => $current->id, 'version' => 1],
            [$current->site_id],
            recipientIds: $recipients,
        );
    }
}
