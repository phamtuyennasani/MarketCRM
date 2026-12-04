<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Models\UserSiteAssignmentHistory;
use App\Modules\Identity\Access;
use App\Modules\Identity\StaffSitePolicy;
use App\Support\Http\PageParameters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class IdentityQuery
{
    public function __construct(private Access $access, private StaffSitePolicy $staffSitePolicy) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{data: list<array<string, mixed>>, total: int, filters: array<string, mixed>}
     */
    public function sites(User $actor, array $input, PageParameters $page): array
    {
        $this->access->authorize($actor, 'identity.manage');
        $filters = $this->filters($input, ['search', 'active']);
        $query = Site::query()->withCount('users');
        if ($filters['active'] !== 'all') {
            $query->where('is_active', $filters['active'] === '1');
        }
        if ($filters['search'] !== '') {
            $like = $this->like($filters['search']);
            $query->where(fn (Builder $q) => $q->where('code', 'like', $like)->orWhere('name', 'like', $like));
        }
        $rows = $query->orderBy('code')->orderBy('id')->paginate($page->perPage, ['*'], 'page', $page->page);

        return [
            'data' => array_values($rows->getCollection()->map(fn (Site $site): array => $this->siteRow($site))->all()),
            'total' => $rows->total(),
            'filters' => $filters,
        ];
    }

    /** @return array<string, mixed> */
    public function site(User $actor, string $id): array
    {
        $this->access->authorize($actor, 'identity.manage');
        $site = Site::query()->with(['users' => fn ($q) => $q->with('roles')->orderBy('name')])->findOrFail($id);

        return [
            ...$this->siteRow($site),
            'users' => $site->users->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'is_active' => (bool) $user->is_active,
                'roles' => $user->roles->map(fn (Role $role): array => $role->only(['id', 'code', 'name']))->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{data: list<array<string, mixed>>, total: int, filters: array<string, mixed>}
     */
    public function users(User $actor, array $input, PageParameters $page): array
    {
        $this->access->authorize($actor, 'identity.manage');
        $filters = $this->filters($input, ['search', 'active', 'site_id', 'role_id']);
        $query = User::query()->with(['roles', 'sites']);
        if ($filters['active'] !== 'all') {
            $query->where('is_active', $filters['active'] === '1');
        }
        if ($filters['site_id'] !== null) {
            $query->whereHas('sites', fn (Builder $q) => $q->where('sites.id', $filters['site_id']));
        }
        if ($filters['role_id'] !== null) {
            $query->whereHas('roles', fn (Builder $q) => $q->where('roles.id', $filters['role_id']));
        }
        if ($filters['search'] !== '') {
            $like = $this->like($filters['search']);
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('username', 'like', $like)->orWhere('email', 'like', $like));
        }
        $rows = $query->orderBy('name')->orderBy('id')->paginate($page->perPage, ['*'], 'page', $page->page);

        return [
            'data' => array_values($rows->getCollection()->map(fn (User $user): array => $this->userRow($user))->all()),
            'total' => $rows->total(),
            'filters' => $filters,
        ];
    }

    /** @return array<string, mixed> */
    public function user(User $actor, string $id): array
    {
        $this->access->authorize($actor, 'identity.manage');
        $user = User::query()->with(['roles', 'sites'])->findOrFail($id);
        $histories = UserSiteAssignmentHistory::query()
            ->with(['fromSite', 'toSite', 'changer'])
            ->where('user_id', $user->id)
            ->orderByDesc('changed_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return [
            ...$this->userRow($user),
            'site_assignment_history' => $histories->map(fn (UserSiteAssignmentHistory $row): array => [
                'id' => $row->id,
                'from_site' => $row->fromSite?->only(['id', 'code', 'name']),
                'to_site' => $row->toSite?->only(['id', 'code', 'name']),
                'from_site_ids' => $row->from_site_ids,
                'to_site_ids' => $row->to_site_ids,
                'changed_by' => $row->changer->only(['id', 'name', 'username']),
                'changed_at' => $row->changed_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'note' => $row->note,
            ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{data: list<array<string, mixed>>, total: int, filters: array<string, mixed>}
     */
    public function roles(User $actor, array $input, PageParameters $page): array
    {
        $this->access->authorize($actor, 'identity.manage');
        $filters = $this->filters($input, ['search']);
        $query = Role::query()->with('permissions')->withCount('users');
        if ($filters['search'] !== '') {
            $like = $this->like($filters['search']);
            $query->where(fn (Builder $q) => $q->where('code', 'like', $like)->orWhere('name', 'like', $like));
        }
        $rows = $query->orderBy('code')->orderBy('id')->paginate($page->perPage, ['*'], 'page', $page->page);

        return [
            'data' => array_values($rows->getCollection()->map(fn (Role $role): array => $this->roleRow($role))->all()),
            'total' => $rows->total(),
            'filters' => $filters,
        ];
    }

    /** @return array<string, mixed> */
    public function role(User $actor, string $id): array
    {
        $this->access->authorize($actor, 'identity.manage');

        return $this->roleRow(Role::query()->with('permissions')->withCount('users')->findOrFail($id));
    }

    /** @return list<array<string, mixed>> */
    public function permissions(User $actor): array
    {
        $this->access->authorize($actor, 'identity.manage');

        return array_values(Permission::query()->orderBy('code')->get(['id', 'code', 'name', 'is_site_scoped'])
            ->map(fn (Permission $permission): array => [
                'id' => $permission->id,
                'code' => $permission->code,
                'name' => $permission->name,
                'is_site_scoped' => (bool) $permission->is_site_scoped,
            ])->all());
    }

    /** @return array<string, mixed> */
    private function siteRow(Site $site): array
    {
        return [
            'id' => $site->id,
            'code' => $site->code,
            'name' => $site->name,
            'location_note' => $site->location_note,
            'is_active' => (bool) $site->is_active,
            'opening_status' => $site->opening_status,
            'ready_at' => $site->ready_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'users_count' => (int) ($site->getAttribute('users_count') ?? $site->users->count()),
            'version' => $site->version,
            'created_at' => $site->created_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'updated_at' => $site->updated_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
        ];
    }

    /** @return array<string, mixed> */
    private function userRow(User $user): array
    {
        $sites = $user->sites->sortBy('code')->values();
        /** @var list<string> $roleIds */
        $roleIds = array_values(array_map('strval', $user->roles->pluck('id')->all()));

        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'version' => $user->version,
            'single_site_required' => $this->staffSitePolicy->requiresSingleSiteForRoles($roleIds),
            'site_id' => $sites->count() === 1 ? $sites[0]->id : null,
            'sites' => $sites->map(fn (Site $site): array => $site->only(['id', 'code', 'name', 'is_active']))->all(),
            'roles' => $user->roles->sortBy('code')->values()->map(fn (Role $role): array => $role->only(['id', 'code', 'name']))->all(),
            'created_at' => $user->created_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'updated_at' => $user->updated_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
        ];
    }

    /** @return array<string, mixed> */
    private function roleRow(Role $role): array
    {
        return [
            'id' => $role->id,
            'code' => $role->code,
            'name' => $role->name,
            'version' => $role->version,
            'users_count' => (int) ($role->getAttribute('users_count') ?? 0),
            'permissions' => $role->permissions->sortBy('code')->values()->map(fn (Permission $p): array => [
                'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'is_site_scoped' => (bool) $p->is_site_scoped,
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $allowed
     * @return array<string, mixed>
     */
    private function filters(array $input, array $allowed): array
    {
        $filtered = array_diff_key($input, array_flip(['page', 'per_page']));
        if (array_diff(array_keys($filtered), $allowed) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc không được hỗ trợ.']);
        }
        $rules = [
            'search' => ['nullable', 'string', 'max:200'],
            'active' => ['nullable', Rule::in(['all', '1', '0'])],
            'site_id' => ['nullable', 'uuid'],
            'role_id' => ['nullable', 'uuid'],
        ];
        $values = Validator::make($filtered, array_intersect_key($rules, array_flip($allowed)))->validate();

        return [
            'search' => trim((string) ($values['search'] ?? '')),
            'active' => $values['active'] ?? 'all',
            'site_id' => $values['site_id'] ?? null,
            'role_id' => $values['role_id'] ?? null,
        ];
    }

    private function like(string $search): string
    {
        return '%'.addcslashes($search, '\\%_').'%';
    }
}
