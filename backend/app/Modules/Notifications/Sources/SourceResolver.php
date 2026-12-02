<?php

namespace App\Modules\Notifications\Sources;

use App\Models\User;

interface SourceResolver
{
    /**
     * Snapshot only server-resolved recipients at the business transition.
     *
     * @param  array<string, mixed>  $sourceRef
     * @param  list<string>  $siteIds
     * @return list<string>
     */
    public function recipientIds(array $sourceRef, array $siteIds): array;

    /**
     * @param  array<string, mixed>  $sourceRef
     * @param  list<string>  $siteIds
     */
    public function canView(User $user, array $sourceRef, array $siteIds): bool;

    /**
     * Plain text only. route must be an internal path, never arbitrary URLs.
     *
     * @param  array<string, mixed>  $sourceRef
     * @param  list<string>  $siteIds
     * @return array{title: string, body: string, route: string|null}
     */
    public function describe(User $user, array $sourceRef, array $siteIds): array;

    /** @param array<string, mixed> $sourceRef */
    public function isActionable(array $sourceRef): bool;

    /**
     * Whether this event still warrants a push. A completed result can be
     * deliverable without requiring a business action; TTL and current ACL
     * remain enforced by the notification engine.
     *
     * @param  array<string, mixed>  $sourceRef
     */
    public function isDeliverable(array $sourceRef): bool;
}
