<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Notifications;

use App\Models\NotificationEvent;
use App\Models\RefundObligation;
use App\Models\ReturnFinancialResolution;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use App\Support\Commands\CommandContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class RefundNotifications
{
    public const string REQUESTED = 'return-financial-resolution.requested';

    public const string APPROVED = 'return-financial-resolution.approved';

    public const string AVAILABLE = 'refund-obligation.available';

    public function __construct(private RecordNotificationEvent $events) {}

    public function requested(ReturnFinancialResolution $source, CommandContext $context): NotificationEvent
    {
        return $this->record(self::REQUESTED, $source, $context, 1);
    }

    public function approved(ReturnFinancialResolution $source, CommandContext $context): NotificationEvent
    {
        return $this->record(self::APPROVED, $source, $context, 2);
    }

    public function available(RefundObligation $source, CommandContext $context): NotificationEvent
    {
        return $this->record(self::AVAILABLE, $source, $context, 1);
    }

    private function record(string $type, ReturnFinancialResolution|RefundObligation $source, CommandContext $context, int $version): NotificationEvent
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Refund notifications must share the owning financial or stock transaction.');
        }
        $ref = ['id' => $source->id, 'version' => $version];
        $proven = RefundNotificationSource::read($type, $ref, [$source->site_id], $context);
        if ($proven === null) {
            throw new LogicException('Refund notification needs its exact typed transition and owning command claim.');
        }
        $key = hash('sha256', $type.'|'.$source->id.'|'.$version);
        $existing = NotificationEvent::query()->where('event_key', $key)->first();
        $recipients = $existing?->getAttribute('recipient_ids');
        if ($existing !== null && ! is_array($recipients)) {
            throw new LogicException('Refund event recipients must remain an immutable decoded snapshot.');
        }
        $recipients ??= (new RefundSourceResolver($type, app(Access::class)))->recipients($proven);
        $recipientIds = [];
        foreach ($recipients as $recipient) {
            if (! is_string($recipient) || ! Str::isUuid($recipient)) {
                throw new LogicException('Refund event recipients must contain verified user identifiers.');
            }
            $recipientIds[] = $recipient;
        }

        return $this->events->record($key, $type, 'finance', $ref, [$source->site_id], recipientIds: $recipientIds);
    }
}
