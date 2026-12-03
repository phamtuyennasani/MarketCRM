<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Notifications;

use App\Models\NotificationEvent;
use App\Models\TransferResolution;
use App\Models\TransferReturnClosure;
use App\Models\TransferReturnConfirmation;
use App\Models\TransferReturnReceipt;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use Illuminate\Support\Facades\DB;
use LogicException;

final class TransferReturnNotifications
{
    public const string REQUESTED = 'transfer.return.requested';

    public const string RECEIVED = 'transfer.return.received';

    public const string CONFIRMED = 'transfer.return.confirmed';

    public const string CLOSED = 'transfer.return.closed';

    public function __construct(private RecordNotificationEvent $events) {}

    public function requested(TransferResolution $resolution): NotificationEvent
    {
        return $this->record(self::REQUESTED, $resolution->id);
    }

    public function received(TransferReturnReceipt $receipt): NotificationEvent
    {
        return $this->record(self::RECEIVED, $receipt->id);
    }

    public function confirmed(TransferReturnConfirmation $confirmation): NotificationEvent
    {
        return $this->record(self::CONFIRMED, $confirmation->id);
    }

    public function closed(TransferReturnClosure $closure): NotificationEvent
    {
        return $this->record(self::CLOSED, $closure->id);
    }

    private function record(string $type, string $id): NotificationEvent
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Return notifications must share their business transaction.');
        }
        $source = match ($type) {
            self::REQUESTED => TransferResolution::query()->findOrFail($id),
            self::RECEIVED => TransferReturnReceipt::query()->where('status', 'POSTED')->findOrFail($id),
            self::CONFIRMED => TransferReturnConfirmation::query()->findOrFail($id),
            self::CLOSED => TransferReturnClosure::query()->findOrFail($id),
            default => throw new LogicException('Unsupported return notification transition.'),
        };
        $transfer = $source instanceof TransferResolution ? $source->transfer : $source->resolution->transfer;
        $sites = [$transfer->source_site_id, $transfer->destination_site_id];
        sort($sites, SORT_STRING);
        $key = hash('sha256', $type.'|'.$id.'|1');
        $existing = NotificationEvent::query()->where('event_key', $key)->first();

        return $this->events->record($key, $type, 'transfer', ['id' => $id, 'version' => 1], $sites,
            recipientIds: $existing?->recipient_ids);
    }
}
