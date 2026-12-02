<?php

namespace Tests\Support\Notifications;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceResolver;

final class FixtureResolver implements SourceResolver
{
    public bool $actionable = true;

    public ?bool $deliverable = null;

    public array $recipients = [];

    public string $route = '/crm/fixture/source';

    public string $title = 'Phiếu thử nghiệm';

    public string $body = '<b>Nội dung hiện tại</b>';

    public function recipientIds(array $sourceRef, array $siteIds): array
    {
        return $this->recipients;
    }

    public function canView(User $user, array $sourceRef, array $siteIds): bool
    {
        foreach ($siteIds as $siteId) {
            if (app(Access::class)->allows($user, 'fixture.notification.view', $siteId)) {
                return true;
            }
        }

        return false;
    }

    public function describe(User $user, array $sourceRef, array $siteIds): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'route' => $this->route];
    }

    public function isActionable(array $sourceRef): bool
    {
        return $this->actionable;
    }

    public function isDeliverable(array $sourceRef): bool
    {
        return $this->deliverable ?? $this->actionable;
    }
}
