<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SiteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string|null $location_note
 * @property bool $is_active
 * @property string $opening_status
 * @property CarbonImmutable|null $ready_at
 * @property int $version
 */
class Site extends CrmModel
{
    /** @use HasFactory<SiteFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'ready_at' => 'immutable_datetime', 'version' => 'integer'];
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_sites');
    }
}
