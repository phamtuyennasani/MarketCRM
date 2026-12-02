<?php

namespace App\Modules\Purchasing\Notifications;

use App\Models\GoodsReceipt;
use App\Models\NotificationEvent;
use App\Models\PurchasePlan;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use Illuminate\Support\Facades\DB;
use LogicException;

final class PurchasingNotifications
{
    public const string SENT = 'purchase-plan.sent';

    public const string COMPLETED = 'purchase-plan.completed';

    public const string DISCREPANCY = 'goods-receipt.discrepancy';

    public function __construct(private RecordNotificationEvent $events) {}

    public function sent(PurchasePlan $plan): NotificationEvent
    {
        return $this->record(self::SENT, $plan);
    }

    public function completed(PurchasePlan $plan): NotificationEvent
    {
        return $this->record(self::COMPLETED, $plan);
    }

    public function discrepancy(GoodsReceipt $receipt): NotificationEvent
    {
        return $this->record(self::DISCREPANCY, $receipt);
    }

    private function record(string $type, PurchasePlan|GoodsReceipt $source): NotificationEvent
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Purchasing notifications must share the business transaction.');
        }
        // Resolve persisted state, never model attributes supplied by a client or
        // a stale model retained before the business transition.
        $current = $source->newQuery()->whereKey($source->id)->lockForUpdate()->firstOrFail();
        $valid = match ($type) {
            self::SENT => $current instanceof PurchasePlan && $current->status === 'SENT' && $current->sent_at !== null,
            self::COMPLETED => $current instanceof PurchasePlan && $current->status === 'RECEIVED' && $current->completed_at !== null,
            self::DISCREPANCY => $current instanceof GoodsReceipt && $current->status === 'POSTED' && $current->has_discrepancy,
            default => false,
        };
        if (! $valid) {
            throw new LogicException('Purchasing notification does not match the persisted business transition.');
        }

        $key = hash('sha256', $type.'|'.$current->id.'|'.$current->version);
        $existing = NotificationEvent::query()->where('event_key', $key)->first();
        $recipients = $existing?->getAttribute('recipient_ids');
        if ($existing && ! is_array($recipients)) {
            throw new LogicException('Persisted purchasing notification recipients must be a decoded snapshot.');
        }

        // A repeated producer call preserves recipients resolved at the original
        // transition, even if assignments changed afterwards.
        return $this->events->record($key, $type, 'purchase', ['id' => $current->id, 'version' => $current->version],
            [$current->site_id], recipientIds: $recipients);
    }
}
