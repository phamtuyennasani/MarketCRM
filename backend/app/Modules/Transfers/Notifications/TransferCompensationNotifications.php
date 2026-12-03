<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Notifications;

use App\Models\NotificationEvent;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use Illuminate\Support\Facades\DB;
use LogicException;

final class TransferCompensationNotifications
{
    public const string CREATED = 'transfer.compensation.created';

    public const string CONFIRMED = 'transfer.compensation.confirmed';

    public const string POSTED = 'transfer.compensation.posted';

    public const string CANCELLED = 'transfer.compensation.cancelled';

    public function __construct(private RecordNotificationEvent $events) {}

    public function created(TransferCompensation $case): NotificationEvent
    {
        return $this->record(self::CREATED, $case);
    }

    public function confirmed(TransferCompensationConfirmation $confirmation): NotificationEvent
    {
        return $this->record(self::CONFIRMED, $confirmation);
    }

    public function posted(TransferCompensation $case): NotificationEvent
    {
        return $this->record(self::POSTED, $case);
    }

    public function cancelled(TransferCompensation $case): NotificationEvent
    {
        return $this->record(self::CANCELLED, $case);
    }

    private function record(string $type, TransferCompensation|TransferCompensationConfirmation $source): NotificationEvent
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Compensation notification must share its business transaction.');
        }
        $case = $source instanceof TransferCompensation ? $source : $source->compensation;
        $sites = [$case->source_site_id, $case->destination_site_id];
        sort($sites, SORT_STRING);
        $key = hash('sha256', $type.'|'.$source->id.'|1');
        $existing = NotificationEvent::query()->where('event_key', $key)->first();

        return $this->events->record($key, $type, 'transfer', ['id' => $source->id, 'version' => 1], $sites, recipientIds: $existing?->recipient_ids);
    }
}
