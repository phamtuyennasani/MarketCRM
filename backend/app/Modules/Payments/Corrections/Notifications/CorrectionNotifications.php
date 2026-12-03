<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Notifications;

use App\Models\NotificationEvent;
use App\Models\SettlementCorrection;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use Illuminate\Support\Facades\DB;
use LogicException;

final class CorrectionNotifications
{
    public const string REQUESTED = 'settlement-correction.requested';

    public const string POSTED = 'settlement-correction.posted';

    public const string REJECTED = 'settlement-correction.rejected';

    public function __construct(private RecordNotificationEvent $events) {}

    public function requested(SettlementCorrection $source): NotificationEvent
    {
        return $this->record(self::REQUESTED, $source, 1);
    }

    public function posted(SettlementCorrection $source): NotificationEvent
    {
        return $this->record(self::POSTED, $source, 2);
    }

    public function rejected(SettlementCorrection $source): NotificationEvent
    {
        return $this->record(self::REJECTED, $source, 2);
    }

    private function record(string $type, SettlementCorrection $source, int $version): NotificationEvent
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Correction notifications must share the business transaction.');
        }
        $reference = ['id' => $source->id, 'version' => $version];
        $persisted = CorrectionNotificationSource::read($type, $reference, pendingClaim: true);
        if ($persisted === null || $persisted->site_id !== $source->site_id) {
            throw new LogicException('Correction notification requires its persisted transition and matching command owner.');
        }
        $key = hash('sha256', $type.'|'.$source->id.'|'.$version);
        $existing = NotificationEvent::query()->where('event_key', $key)->first();
        $recipients = $existing?->getAttribute('recipient_ids');
        if ($existing !== null && ! is_array($recipients)) {
            throw new LogicException('Correction notification recipients must be a decoded immutable snapshot.');
        }

        return $this->events->record($key, $type, 'finance', $reference, [$persisted->site_id], recipientIds: $recipients);
    }
}
