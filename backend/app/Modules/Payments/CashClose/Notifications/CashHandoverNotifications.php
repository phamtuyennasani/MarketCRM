<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Notifications;

use App\Models\CashHandover;
use App\Models\CashHandoverReceipt;
use App\Models\CashHandoverResolution;
use App\Models\NotificationEvent;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use App\Support\Commands\CommandContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class CashHandoverNotifications
{
    public const string SENT = 'cash-handover.sent';

    public const string RECEIVED = 'cash-handover.received';

    public const string DISCREPANCY = 'cash-handover.discrepancy';

    public const string RESOLVED = 'cash-handover.resolved';

    public const array TYPES = [self::SENT, self::RECEIVED, self::DISCREPANCY, self::RESOLVED];

    public function __construct(private RecordNotificationEvent $events) {}

    public function sent(CashHandover $source, CommandContext $context): NotificationEvent
    {
        $version = $source->sent_manifest['sent_version'] ?? null;
        if (! is_int($version)) {
            throw new LogicException('A handover event needs its immutable sent version.');
        }

        return $this->record(self::SENT, $source, $context, $version);
    }

    public function received(CashHandoverReceipt $source, CommandContext $context): NotificationEvent
    {
        return $this->record(self::RECEIVED, $source, $context, 1);
    }

    public function discrepancy(CashHandoverResolution $source, CommandContext $context): NotificationEvent
    {
        return $this->record(self::DISCREPANCY, $source, $context, 1);
    }

    public function resolved(CashHandoverResolution $source, CommandContext $context): NotificationEvent
    {
        return $this->record(self::RESOLVED, $source, $context, 1);
    }

    private function record(string $type, CashHandover|CashHandoverReceipt|CashHandoverResolution $source, CommandContext $context, int $version): NotificationEvent
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Handover notifications must share their actual command transaction.');
        }
        $ref = ['id' => $source->id, 'version' => $version];
        $proven = CashHandoverNotificationSource::read($type, $ref, [$source->site_id], $context);
        if ($proven === null) {
            throw new LogicException('Handover notification needs its exact typed transition and current command claim.');
        }
        $key = hash('sha256', $type.'|'.$source->id.'|'.$version);
        $existing = NotificationEvent::query()->where('event_key', $key)->first();
        $recipients = $existing?->getAttribute('recipient_ids');
        if ($existing !== null && ! is_array($recipients)) {
            throw new LogicException('Handover event recipient snapshot must remain decoded and immutable.');
        }
        $recipients ??= (new CashHandoverSourceResolver($type, app(Access::class)))->recipients($proven);
        $ids = [];
        foreach ($recipients as $id) {
            if (! is_string($id) || ! Str::isUuid($id)) {
                throw new LogicException('Handover notification recipients must be verified user identifiers.');
            }
            $ids[] = $id;
        }

        return $this->events->record($key, $type, 'finance', $ref, [$source->site_id], recipientIds: $ids);
    }
}
