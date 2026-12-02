<?php

namespace App\Models;

/**
 * @property string $id
 * @property string $user_id
 * @property string $category
 * @property bool $push_enabled
 */
class NotificationPreference extends CrmModel
{
    protected function casts(): array
    {
        return ['push_enabled' => 'boolean'];
    }
}
