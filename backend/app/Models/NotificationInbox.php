<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $event_id
 * @property string $user_id
 * @property int $recipient_sequence
 * @property string $category
 * @property array<string, mixed> $source_ref
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $resolved_at
 * @property-read NotificationEvent $event
 */
class NotificationInbox extends CrmModel
{
    protected $table = 'notification_inbox';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['source_ref' => 'array', 'recipient_sequence' => 'integer', 'created_at' => 'immutable_datetime', 'read_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<NotificationEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(NotificationEvent::class, 'event_id');
    }
}
