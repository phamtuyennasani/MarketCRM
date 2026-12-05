<?php

namespace App\Modules\Notifications\Actions;

use App\Models\NotificationEvent;
use App\Modules\Notifications\Jobs\ProcessNotificationEventJob;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;
use Throwable;

final class RecordNotificationEvent
{
    public function __construct(private SourceRegistry $sources, private Clock $clock, private CanonicalPayload $canonical) {}

    /**
     * @param  array<string, mixed>  $sourceRef
     * @param  list<string>  $siteIds
     * @param  list<string>|null  $recipientIds
     */
    public function record(string $eventKey, string $type, string $category, array $sourceRef, array $siteIds, ?array $recipientIds = null, ?DateTimeImmutable $expiresAt = null): NotificationEvent
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Notification events must share the business transaction.');
        }
        $resolver = $this->sources->require($type);
        $recipientIds ??= $resolver->recipientIds($sourceRef, $siteIds);
        $siteIds = array_values(array_unique($siteIds));
        $recipientIds = array_values(array_unique($recipientIds));
        sort($siteIds, SORT_STRING);
        sort($recipientIds, SORT_STRING);
        Validator::make(compact('eventKey', 'type', 'category', 'sourceRef', 'siteIds', 'recipientIds'), [
            'eventKey' => ['required', 'regex:/\A[a-f0-9]{64}\z/D'],
            'type' => ['required', 'string', 'max:100'],
            'category' => ['required', Rule::in(config('notifications.categories'))],
            'sourceRef' => ['required', 'array'],
            'sourceRef.id' => ['required', 'string', 'max:191'],
            'sourceRef.version' => ['required', 'integer', 'min:1'],
            'siteIds' => ['required', 'array', 'min:1'], 'siteIds.*' => ['required', 'uuid'],
            'recipientIds' => ['present', 'array'], 'recipientIds.*' => ['required', 'uuid'],
        ])->validate();
        $hash = $this->canonical->hash(compact('type', 'category', 'sourceRef', 'siteIds', 'recipientIds'));
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        $expiresAt = ($expiresAt ?? $now->modify('+'.config('notifications.push_ttl_seconds').' seconds'))->setTimezone(new DateTimeZone('UTC'));
        // insertOrIgnore only races on the event key: all fields were validated above.
        DB::table('notification_events')->insertOrIgnore([
            'id' => (string) Str::uuid(), 'event_key' => $eventKey, 'type' => $type, 'category' => $category,
            'source_ref' => json_encode($sourceRef, JSON_THROW_ON_ERROR), 'site_ids' => json_encode($siteIds, JSON_THROW_ON_ERROR),
            'recipient_ids' => json_encode($recipientIds, JSON_THROW_ON_ERROR), 'content_hash' => $hash,
            'status' => 'PENDING', 'available_at' => $now->format('Y-m-d H:i:s.u'),
            'expires_at' => $expiresAt->format('Y-m-d H:i:s.u'),
            'created_at' => $now->format('Y-m-d H:i:s.u'), 'updated_at' => $now->format('Y-m-d H:i:s.u'),
        ]);
        $event = NotificationEvent::query()->where('event_key', $eventKey)->firstOrFail();
        if (! hash_equals($event->content_hash, $hash)) {
            throw new LogicException('Notification event key reused with different business content.');
        }

        if ((bool) config('notifications.dispatch_after_commit', false)) {
            $eventId = $event->id;
            DB::afterCommit(static function () use ($eventId): void {
                try {
                    ProcessNotificationEventJob::dispatch($eventId);
                } catch (Throwable $error) {
                    // The business transaction is committed; the outbox remains recoverable.
                    Log::warning('notification.outbox.enqueue_failed', [
                        'event_id' => $eventId,
                        'error_code' => class_basename($error),
                    ]);
                }
            });
        }

        return $event;
    }
}
