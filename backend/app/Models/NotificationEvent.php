<?php

namespace App\Models;

use Carbon\CarbonImmutable;

/**
 * @property string $id
 * @property string $event_key
 * @property string $type
 * @property string $category
 * @property array<string, mixed> $source_ref
 * @property list<string> $site_ids
 * @property list<string> $recipient_ids
 * @property string $content_hash
 * @property string $status
 * @property CarbonImmutable $available_at
 * @property CarbonImmutable $expires_at
 * @property string|null $lease_token
 * @property CarbonImmutable|null $lease_until
 */
class NotificationEvent extends CrmModel
{
    protected function casts(): array
    {
        return ['source_ref' => 'array', 'site_ids' => 'array', 'recipient_ids' => 'array', 'available_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'lease_until' => 'immutable_datetime'];
    }
}
