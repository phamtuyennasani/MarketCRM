<?php

namespace App\Modules\Identity;

use App\Models\Permission;
use App\Models\Site;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;

final class Access
{
    public function allows(User $user, string $permission, ?string $siteId = null): bool
    {
        // Never trust loaded relations or an actor retained by a long-lived worker.
        if (! User::query()->whereKey($user->id)->where('is_active', true)->exists()) {
            return false;
        }
        $definition = Permission::query()->where('code', $permission)->first();
        if (! $definition || ! $user->roles()->whereHas('permissions', fn ($query) => $query->whereKey($definition->id))->exists()) {
            return false;
        }

        // Assignment permits authorized history reads after a site stops operating.
        // Write actions and notification dispatch validate operational active state.
        return ! $definition->is_site_scoped || ($siteId !== null && $user->sites()->whereKey($siteId)->exists());
    }

    public function authorize(User $user, string $permission, ?string $siteId = null): void
    {
        if (! $this->allows($user, $permission, $siteId)) {
            throw new AuthorizationException('Bạn không có quyền thực hiện thao tác tại điểm này.');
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
        if (! User::query()->whereKey($user->id)->where('is_active', true)->exists()) {
            return ['global' => [], 'sites' => []];
        }
        $permissions = Permission::query()->whereHas('roles.users', fn ($query) => $query->whereKey($user->id))->orderBy('code')->get();
        $global = [];
        $sitePermissions = [];
        foreach ($permissions as $permission) {
            if ($permission->is_site_scoped) {
                $sitePermissions[] = $permission->code;
            } else {
                $global[] = $permission->code;
            }
        }

        return [
            'global' => $global,
            'sites' => $this->sites($user)->mapWithKeys(fn ($site) => [$site->id => $sitePermissions])->all(),
        ];
    }
}
