<?php

namespace App\Modules\Notifications;

use App\Models\NotificationInbox;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceRegistry;
use Illuminate\Auth\Access\AuthorizationException;

final class NotificationAccess
{
    public function __construct(private Access $access, private SourceRegistry $sources) {}

    public function authorize(User $user): void
    {
        foreach ($this->access->sites($user, activeOnly: false) as $site) {
            if ($this->access->allows($user, 'notifications.view', $site->id)) {
                return;
            }
        }

        throw new AuthorizationException('Bạn không có quyền xem thông báo tại điểm được phân công.');
    }

    /**
     * @param  array<string, mixed>  $sourceRef
     * @param  list<string>  $siteIds
     */
    public function canView(User $user, string $type, array $sourceRef, array $siteIds): bool
    {
        $resolver = $this->sources->find($type);
        if (! $resolver) {
            return false;
        }
        foreach ($siteIds as $siteId) {
            if ($this->access->allows($user, 'notifications.view', $siteId)) {
                return $resolver->canView($user, $sourceRef, $siteIds);
            }
        }

        return false;
    }

    public function inbox(User $user, NotificationInbox $inbox): bool
    {
        return $inbox->user_id === $user->id
            && $this->canView($user, $inbox->event->type, $inbox->source_ref, $inbox->event->site_ids);
    }

    /** @param list<string> $siteIds */
    public function hasActiveSite(User $user, array $siteIds): bool
    {
        foreach (Site::query()->whereIn('id', $siteIds)->where('is_active', true)->pluck('id') as $siteId) {
            if ($this->access->allows($user, 'notifications.view', $siteId)) {
                return true;
            }
        }

        return false;
    }
}
