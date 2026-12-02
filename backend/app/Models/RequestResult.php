<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $operation
 * @property string $request_key
 * @property string $actor_user_id
 * @property string|null $site_id
 * @property string $payload_hash
 * @property string|null $result_reference
 * @property array<string, mixed>|null $result_payload
 * @property CarbonImmutable|null $posted_at
 */
class RequestResult extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['result_payload' => 'array', 'posted_at' => 'immutable_datetime'];
    }
}
