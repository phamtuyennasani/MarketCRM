<?php

namespace App\Modules\Identity;

use App\Models\Permission;
use App\Models\Site;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class Access
{
    public function __construct(private ?StaffSitePolicy $staffSitePolicy = null) {}

    public function allows(User $user, string $permission, ?string $siteId = null): bool
    {
        // Read current account, role and assignment in the same statement.
        // Assignment permits history reads after a site stops operating.
        $allowed = Permission::query()->where('code', $permission)->whereHas('roles.users',
            fn (Builder $users) => $users->whereKey($user->id)->where('users.is_active', true)
                ->where(function (Builder $scope) use ($siteId): void {
                    $scope->where('permissions.is_site_scoped', false);
                    if ($siteId !== null) {
                        $scope->orWhereHas('sites', fn (Builder $sites) => $sites->whereKey($siteId));
                    }
                }))->exists();

        if (! $allowed || $siteId === null) {
            return $allowed;
        }

        $policy = $this->staffSitePolicy ?? new StaffSitePolicy;
        if ($policy->isStallOperationPermission($permission) && $policy->requiresSingleSiteForUser($user)) {
            $assignedActiveSites = $user->sites()->where('sites.is_active', true)->count();
            if ($assignedActiveSites !== 1) {
                return false;
            }
        }

        return true;
    }

    public function authorize(User $user, string $permission, ?string $siteId = null): void
    {
        if (! $this->allows($user, $permission, $siteId)) {
            throw new AuthorizationException('Bạn không có quyền thực hiện thao tác tại điểm này.');
        }
    }

    /** @param list<string> $siteIds */
    public function authorizeSites(User $user, string $permission, array $siteIds): void
    {
        if (count($siteIds) === 1) {
            $this->authorize($user, $permission, $siteIds[0]);

            return;
        }

        $scope = $this->siteAccess($user, activeOnly: false);
        if ($siteIds === [] || array_diff($siteIds, $scope->sitesWith([$permission])->modelKeys()) !== []) {
            throw new AuthorizationException('Bạn không có quyền xem một hoặc nhiều sạp đã chọn.');
        }
    }

    /** @return Collection<int, Site> */
    public function sites(User $user, bool $activeOnly = true): Collection
    {
        if (! User::query()->whereKey($user->id)->where('is_active', true)->exists()) {
            return new Collection;
        }

        return $user->sites()->when($activeOnly, fn ($query) => $query->where('is_active', true))->orderBy('code')->get();
    }

    /** @return array{global: list<string>, sites: array<string, list<string>>} */
    public function permissions(User $user): array
    {
        return $this->siteAccess($user)->permissions();
    }

    /** Read once for UI choices. Commands still call authorize at their decision point. */
    public function siteAccess(User $user, bool $activeOnly = true): SiteAccess
    {
        $permissions = Permission::query()->whereHas('roles.users', fn (Builder $users) => $users->whereKey($user->id)->where('users.is_active', true))
            ->orderBy('code')->get(['code', 'is_site_scoped']);
        $global = [];
        $scoped = [];
        foreach ($permissions as $permission) {
            if ($permission->is_site_scoped) {
                $scoped[] = $permission->code;
            } else {
                $global[] = $permission->code;
            }
        }

        return new SiteAccess($this->sites($user, $activeOnly), $global, $scoped);
    }
}
