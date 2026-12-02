<?php

namespace App\Models;

use Carbon\CarbonImmutable;

/**
 * @property string $id
 * @property string $inbox_id
 * @property string $installation_id
 * @property int $binding_version
 * @property string $status
 * @property int $attempts
 * @property CarbonImmutable $next_attempt_at
 * @property string|null $lease_token
 * @property CarbonImmutable|null $lease_until
 * @property string|null $provider_message_id
 * @property string|null $error_code
 */
class NotificationDelivery extends CrmModel
{
    protected function casts(): array
    {
        return ['binding_version' => 'integer', 'attempts' => 'integer', 'next_attempt_at' => 'immutable_datetime', 'lease_until' => 'immutable_datetime'];
    }
}
