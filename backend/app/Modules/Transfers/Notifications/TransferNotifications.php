<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Notifications;

use App\Models\NotificationEvent;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferReceipt;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use Illuminate\Support\Facades\DB;
use LogicException;

final class TransferNotifications
{
    public const string DISPATCHED = 'transfer.dispatched';

    public const string RECEIVED = 'transfer.received';

    public const string DISCREPANCY = 'transfer.discrepancy';

    public function __construct(private RecordNotificationEvent $events) {}

    public function dispatched(Transfer $transfer): NotificationEvent
    {
        $this->assertTransaction();
        $source = Transfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
        if ($source->dispatched_at === null || $source->dispatched_by === null || $source->dispatched_version === null
            || in_array($source->status, ['DRAFT', 'CANCELLED'], true)) {
            throw new LogicException('Transfer dispatch notification requires a persisted dispatch.');
        }

        return $this->record(self::DISPATCHED, $source->id, $source->dispatched_version, $source);
    }

    public function received(TransferReceipt $receipt): NotificationEvent
    {
        $this->assertTransaction();
        $source = TransferReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
        if ($source->status !== 'POSTED' || $source->version !== 1) {
            throw new LogicException('Transfer receipt notification requires a posted receipt.');
        }

        return $this->record(self::RECEIVED, $source->id, $source->version, $source->transfer);
    }

    public function discrepancy(TransferDiscrepancy $discrepancy): NotificationEvent
    {
        $this->assertTransaction();
        $source = TransferDiscrepancy::query()->whereKey($discrepancy->id)->lockForUpdate()->firstOrFail();
        if (! in_array($source->type, ['SHORT', 'EXCESS'], true) || $source->version < 1
            || ! in_array($source->status, ['OPEN', 'RESOLVED'], true)) {
            throw new LogicException('Transfer discrepancy notification requires a persisted declaration.');
        }

        // Progress updates change row.version, but the declaration is one
        // immutable transition. Never emit it again using a progress version.
        return $this->record(self::DISCREPANCY, $source->id, 1, $source->transfer);
    }

    private function assertTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Transfer notifications must share the business transaction.');
        }
    }

    private function record(string $type, string $id, int $version, Transfer $transfer): NotificationEvent
    {
        $key = hash('sha256', $type.'|'.$id.'|'.$version);
        $existing = NotificationEvent::query()->where('event_key', $key)->first();
        $recipients = $existing?->getAttribute('recipient_ids');
        if ($existing && ! is_array($recipients)) {
            throw new LogicException('Persisted notification recipients must be a decoded snapshot.');
        }
        $sites = [$transfer->source_site_id, $transfer->destination_site_id];
        sort($sites, SORT_STRING);

        return $this->events->record($key, $type, 'transfer', ['id' => $id, 'version' => $version], $sites, recipientIds: $recipients);
    }
}
