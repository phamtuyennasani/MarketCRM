<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Sources;

use App\Models\NotificationAnnouncement;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

final class AnnouncementSourceResolver implements SourceResolver
{
    public const string TYPE = 'admin.announcement';

    public function __construct(private Access $access) {}

    public function recipientIds(array $sourceRef, array $siteIds): array
    {
        $announcement = $this->find($sourceRef, $siteIds);
        if ($announcement === null) {
            return [];
        }
        $activeSites = array_values(array_map(
            static fn (mixed $id): string => (string) $id,
            Site::query()->whereIn('id', $announcement->site_ids)->where('is_active', true)->pluck('id')->all(),
        ));
        if ($activeSites === []) {
            return [];
        }
        $query = User::query()
            ->where('is_active', true)
            ->whereHas('sites', fn ($q) => $q->whereIn('sites.id', $activeSites))
            ->orderBy('id');
        if ($announcement->scope_type === 'SELECTED_USERS' && is_array($announcement->target_user_ids)) {
            $query->whereIn('id', $announcement->target_user_ids);
        }

        $recipients = [];
        foreach ($query->cursor() as $user) {
            if ($this->hasNotificationAccessOnSites($user, $activeSites)) {
                $recipients[] = $user->id;
            }
        }

        return $recipients;
    }

    public function canView(User $user, array $sourceRef, array $siteIds): bool
    {
        $announcement = $this->find($sourceRef, $siteIds);
        if ($announcement === null || ! $user->is_active) {
            return false;
        }
        if ($user->id === $announcement->created_by || $this->access->allows($user, 'identity.manage')) {
            return true;
        }
        if ($announcement->scope_type === 'SELECTED_USERS') {
            $targets = $announcement->target_user_ids ?? [];
            if (! in_array($user->id, $targets, true)) {
                return false;
            }
        }

        return $this->hasNotificationAccessOnSites($user, $announcement->site_ids);
    }

    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        if (! $this->canView($user, $sourceRef, $siteIds)) {
            throw new AuthorizationException('Bạn không còn quyền xem thông báo tổng này.');
        }
        $announcement = $this->find($sourceRef, $siteIds);
        if ($announcement === null) {
            throw new AuthorizationException('Thông báo tổng không còn tồn tại.');
        }

        return [
            'title' => $this->plainText($announcement->title),
            'body' => $this->plainText($announcement->body),
            'route' => '/crm/notifications/announcements/'.$announcement->id,
        ];
    }

    public function isActionable(array $sourceRef): bool
    {
        return false;
    }

    public function isDeliverable(array $sourceRef): bool
    {
        return $this->find($sourceRef, null) !== null;
    }

    /**
     * @param  array<string, mixed>  $sourceRef
     * @param  list<string>|null  $siteIds
     */
    private function find(array $sourceRef, ?array $siteIds): ?NotificationAnnouncement
    {
        $id = $sourceRef['id'] ?? null;
        $version = $sourceRef['version'] ?? null;
        if (! is_string($id) || ! Str::isUuid($id) || ! is_int($version) || $version < 1) {
            return null;
        }
        $announcement = NotificationAnnouncement::query()->whereKey($id)->first();
        if ($announcement === null || $announcement->version !== $version) {
            return null;
        }
        if ($siteIds !== null) {
            $expected = $announcement->site_ids;
            sort($expected, SORT_STRING);
            $given = array_values(array_unique($siteIds));
            sort($given, SORT_STRING);
            if ($expected !== $given) {
                return null;
            }
        }

        return $announcement;
    }

    /** @param list<string> $siteIds */
    private function hasNotificationAccessOnSites(User $user, array $siteIds): bool
    {
        foreach ($siteIds as $siteId) {
            if ($this->access->allows($user, 'notifications.view', $siteId)) {
                return true;
            }
        }

        return false;
    }

    private function plainText(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', strip_tags($value));

        return trim($clean ?? '');
    }
}
