<?php

namespace App\Models;

use Carbon\CarbonImmutable;

/**
 * @property string $id
 * @property string $user_id
 * @property string $auth_device_id
 * @property string $platform
 * @property string $project
 * @property string $environment
 * @property string $fid
 * @property string $fid_hash
 * @property int $binding_version
 * @property string $ownership_secret_hash
 * @property string $permission_status
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $revoked_at
 */
class PushInstallation extends CrmModel
{
    protected $hidden = ['fid', 'fid_hash', 'ownership_secret_hash'];

    protected function casts(): array
    {
        return ['fid' => 'encrypted', 'binding_version' => 'integer', 'last_seen_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}
