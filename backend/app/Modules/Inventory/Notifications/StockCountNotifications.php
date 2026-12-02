<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Notifications;

use App\Models\NotificationEvent;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockCount;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use Illuminate\Support\Facades\DB;
use LogicException;

final class StockCountNotifications
{
    public const string SUBMITTED = 'stock-count.submitted';

    public const string APPROVED = 'stock-count.approved';

    public const string RETURNED = 'stock-count.returned';

    public const string CLOSED = 'shift.closed';

    public function __construct(private RecordNotificationEvent $events) {}

    public function submitted(StockCount $count): NotificationEvent
    {
        return $this->record(self::SUBMITTED, $count);
    }

    public function approved(StockCount $count): NotificationEvent
    {
        return $this->record(self::APPROVED, $count);
    }

    public function returned(StockCount $count): NotificationEvent
    {
        return $this->record(self::RETURNED, $count);
    }

    public function closed(ShiftCloseSnapshot $snapshot): NotificationEvent
    {
        return $this->record(self::CLOSED, $snapshot);
    }

    private function record(string $type, StockCount|ShiftCloseSnapshot $source): NotificationEvent
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Stock count notifications must share the business transaction.');
        }
        $current = $source->newQuery()->whereKey($source->id)->lockForUpdate()->firstOrFail();
        $valid = match ($type) {
            self::SUBMITTED => $current instanceof StockCount && $current->status === 'SUBMITTED' && $current->submitted_at !== null,
            self::APPROVED => $current instanceof StockCount && in_array($current->status, ['APPROVED', 'POSTING', 'POSTED'], true)
                && $current->approved_at !== null && $current->approved_version !== null,
            self::RETURNED => $current instanceof StockCount && $current->status === 'DRAFT' && $current->returned_at !== null,
            self::CLOSED => $current instanceof ShiftCloseSnapshot
                && $current->shift()->where('status', 'CLOSED')->where('site_id', $current->site_id)->exists(),
            default => false,
        };
        if (! $valid) {
            throw new LogicException('Stock count notification does not match the persisted business transition.');
        }
        $version = $type === self::APPROVED ? $current->getAttribute('approved_version') : $current->getAttribute('version');
        if (! is_int($version) || $version < 1) {
            throw new LogicException('Stock count notification requires a persisted transition version.');
        }
        $key = hash('sha256', $type.'|'.$current->id.'|'.$version);
        $existing = NotificationEvent::query()->where('event_key', $key)->first();
        $recipients = $existing?->getAttribute('recipient_ids');
        if ($existing && ! is_array($recipients)) {
            throw new LogicException('Persisted notification recipients must be a decoded snapshot.');
        }

        return $this->events->record($key, $type, $type === self::CLOSED ? 'shift' : 'stocktake',
            ['id' => $current->id, 'version' => $version], [$current->getAttribute('site_id')], recipientIds: $recipients);
    }
}
