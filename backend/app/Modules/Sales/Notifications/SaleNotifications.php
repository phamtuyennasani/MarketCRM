<?php

declare(strict_types=1);

namespace App\Modules\Sales\Notifications;

use App\Models\NotificationEvent;
use App\Models\Sale;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Emits a notification event inside the owning sale transaction whenever a
 * sale (cash, partial credit, or full credit) is posted at a site, so CRM Web
 * shows an instant Reverb toast and site managers receive inbox + FCM alerts.
 */
final class SaleNotifications
{
    public const string POSTED = 'sale.posted';

    public function __construct(private RecordNotificationEvent $events) {}

    public function posted(Sale $sale): NotificationEvent
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Sale notifications must share the sale transaction.');
        }
        $current = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
        if ($current->status !== 'POSTED') {
            throw new LogicException('Sale notification requires a posted sale.');
        }

        $key = hash('sha256', self::POSTED.'|'.$current->id.'|1');
        $existing = NotificationEvent::query()->where('event_key', $key)->first();
        $recipients = $existing?->getAttribute('recipient_ids');
        if ($existing !== null && ! is_array($recipients)) {
            throw new LogicException('Sale notification recipients must remain a decoded snapshot.');
        }

        return $this->events->record(
            $key,
            self::POSTED,
            'sales',
            ['id' => $current->id, 'version' => 1],
            [$current->site_id],
            recipientIds: $recipients,
        );
    }
}
