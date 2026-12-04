<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string|null $from_site_id
 * @property string|null $to_site_id
 * @property list<string> $from_site_ids
 * @property list<string> $to_site_ids
 * @property string $changed_by
 * @property Carbon $changed_at
 * @property string|null $note
 */
class UserSiteAssignmentHistory extends CrmModel
{
    protected $table = 'user_site_assignment_histories';

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Site, $this> */
    public function fromSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'from_site_id');
    }

    /** @return BelongsTo<Site, $this> */
    public function toSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'to_site_id');
    }

    /** @return BelongsTo<User, $this> */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'from_site_ids' => 'array',
            'to_site_ids' => 'array',
            'changed_at' => 'immutable_datetime',
        ];
    }
}
