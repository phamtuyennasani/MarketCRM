<?php

declare(strict_types=1);

namespace App\Http\Controllers\Office\V1;

use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

final class OfficeSiteScope
{
    public function __construct(private Access $access) {}

    public function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /**
     * Resolve an explicit ?site_id filter (authorizing $permission) or all sites where the actor holds $permission.
     *
     * @param  list<string>  $permissions  Actor must hold at least one of these permissions on each included site.
     * @return list<string>
     */
    public function resolveSites(User $actor, array $permissions, ?string $siteId = null): array
    {
        if ($siteId !== null && $siteId !== '') {
            foreach ($permissions as $permission) {
                if ($this->access->allows($actor, $permission, $siteId)) {
                    return [$siteId];
                }
            }
            throw new AuthorizationException('Bạn không có quyền truy cập tại sạp này.');
        }

        $siteAccess = $this->access->siteAccess($actor, activeOnly: false);
        $ids = [];
        foreach ($permissions as $permission) {
            foreach ($siteAccess->sitesWith([$permission])->modelKeys() as $id) {
                $ids[(string) $id] = true;
            }
        }
        $resolved = array_keys($ids);
        sort($resolved, SORT_STRING);
        if ($resolved === []) {
            throw new AuthorizationException('Bạn không có quyền truy cập tại bất kỳ sạp nào.');
        }

        return $resolved;
    }

    /** @return array<string, mixed> */
    public function body(Request $request, bool $stripRequestKey = true): array
    {
        $data = $request->isJson() ? $request->json()->all() : $request->request->all();
        if ($stripRequestKey) {
            unset($data['request_key']);
        }

        return $data;
    }
}
