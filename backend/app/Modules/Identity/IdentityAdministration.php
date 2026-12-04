<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Models\UserSiteAssignmentHistory;
use App\Modules\Audit\AuditWriter;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class IdentityAdministration
{
    public function __construct(
        private CommandRunner $runner,
        private Access $access,
        private AuditWriter $audit,
        private AccountAccessRevoker $revoker,
        private StaffSitePolicy $staffSitePolicy,
        private Clock $clock,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function saveSite(User $actor, string $requestKey, array $data, ?string $id = null): array
    {
        $context = new CommandContext($actor->id, 'identity.site.save', $requestKey);

        return $this->runner->run($context, ['id' => $id, 'data' => $data], function () use ($actor, $data, $id, $context): array {
            $this->access->authorize($actor, 'identity.manage');
            $this->allowFields($data, ['code', 'name', 'location_note', 'is_active', 'version']);
            $site = $id === null ? new Site : Site::query()->lockForUpdate()->findOrFail($id);
            $validated = Validator::make($data, [
                'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/D', Rule::unique('sites', 'code')->ignore($site->id)],
                'name' => ['required', 'string', 'max:160'],
                'location_note' => ['nullable', 'string', 'max:500'],
                'is_active' => ['required', 'boolean'],
                'version' => [$id === null ? 'sometimes' : 'required', 'integer', 'min:1'],
            ])->validate();
            $this->checkVersion($site, $validated);
            $before = $site->only(['code', 'name', 'location_note', 'is_active', 'version']);
            $wasActive = $site->exists && $site->is_active;
            unset($validated['version']);
            $site->fill($validated)->forceFill(['version' => $site->exists ? $site->version + 1 : 1])->save();
            if ($wasActive && ! $site->is_active) {
                foreach ($site->users()->orderBy('users.id')->get() as $user) {
                    $this->revoker->account($user);
                }
            }
            $this->audit->record($context, 'identity.site.saved', $before, $site->only(['code', 'name', 'location_note', 'is_active', 'version']), $site->id);

            return ['document_id' => $site->id, 'version' => $site->version];
        }, fn () => $this->access->authorize($actor, 'identity.manage'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function saveUser(User $actor, string $requestKey, array $data, ?string $id = null): array
    {
        $context = new CommandContext($actor->id, 'identity.user.save', $requestKey);

        return $this->runner->run($context, ['id' => $id, 'data' => $data], function () use ($actor, $data, $id, $context): array {
            $this->access->authorize($actor, 'identity.manage');
            $this->allowFields($data, ['name', 'username', 'email', 'password', 'is_active', 'role_ids', 'site_ids', 'site_id', 'site_change_note', 'version']);
            $user = $id === null ? new User : User::query()->lockForUpdate()->findOrFail($id);
            if (array_key_exists('username', $data) && is_string($data['username'])) {
                $data['username'] = Username::normalize($data['username']);
            }
            $hasSiteId = array_key_exists('site_id', $data);
            $hasSiteIds = array_key_exists('site_ids', $data);
            if (! $hasSiteIds && $hasSiteId) {
                $data['site_ids'] = $data['site_id'] === null || $data['site_id'] === '' ? [] : [$data['site_id']];
            }
            $validated = Validator::make($data, [
                'name' => ['required', 'string', 'max:255'],
                'username' => ['sometimes', 'required', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9._-]*$/D', Rule::unique('users', 'username')->ignore($user->id)],
                'email' => ['required', 'string', 'email', 'lowercase', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
                'password' => [$id === null ? 'required' : 'nullable', 'string', 'min:12', 'max:255'],
                'is_active' => ['required', 'boolean'],
                'role_ids' => ['present', 'array'], 'role_ids.*' => ['required', 'uuid', 'distinct', 'exists:roles,id'],
                'site_id' => ['nullable', 'uuid', 'exists:sites,id'],
                'site_ids' => ['present', 'array'], 'site_ids.*' => ['required', 'uuid', 'distinct', 'exists:sites,id'],
                'site_change_note' => ['nullable', 'string', 'max:1000'],
                'version' => [$id === null ? 'sometimes' : 'required', 'integer', 'min:1'],
            ])->validate();
            if ($hasSiteId && $hasSiteIds) {
                $expectedFromSingle = ($validated['site_id'] ?? null) === null ? [] : [$validated['site_id']];
                if (array_values($validated['site_ids']) !== $expectedFromSingle) {
                    throw ValidationException::withMessages(['site_id' => 'Không được gửi site_id và site_ids mâu thuẫn nhau.']);
                }
            }
            $this->checkVersion($user, $validated);
            $before = $this->userSnapshot($user);
            $roleIds = array_values($validated['role_ids']);
            $siteIds = array_values($validated['site_ids']);
            sort($siteIds, SORT_STRING);
            $singleSiteRequired = $this->staffSitePolicy->requiresSingleSiteForRoles($roleIds);
            if ($singleSiteRequired && (! $user->exists || (bool) $validated['is_active'])) {
                if ($siteIds === []) {
                    throw ValidationException::withMessages(['site_ids' => 'Nhân viên phải được phân công đúng một sạp đang hoạt động.']);
                }
                if (count($siteIds) > 1) {
                    throw ValidationException::withMessages(['site_ids' => 'Mỗi nhân viên chỉ được phân công đúng một sạp hiện hành.']);
                }
                $assignedSite = Site::query()->whereKey($siteIds[0])->first();
                $newlyAssigned = ! in_array($siteIds[0], $before['site_ids'], true);
                if ($newlyAssigned && (! $assignedSite || ! $assignedSite->is_active)) {
                    throw ValidationException::withMessages(['site_ids' => 'Chỉ phân công nhân viên vào sạp đang hoạt động.']);
                }
            }
            $siteChangeNote = isset($validated['site_change_note']) ? trim((string) $validated['site_change_note']) : null;
            if ($siteChangeNote === '') {
                $siteChangeNote = null;
            }
            $sitesChanged = $before['site_ids'] !== $siteIds;
            $reduced = $user->exists && (array_diff($before['role_ids'], $roleIds) !== [] || array_diff($before['site_ids'], $siteIds) !== []);
            unset($validated['version'], $validated['role_ids'], $validated['site_ids'], $validated['site_id'], $validated['site_change_note']);
            if (empty($validated['password'])) {
                unset($validated['password']);
            }
            $user->forceFill([...$validated, 'version' => $user->exists ? $user->version + 1 : 1])->save();
            $user->roles()->sync($roleIds);
            $user->sites()->sync($siteIds);
            if ($sitesChanged && ($user->wasRecentlyCreated ? $siteIds !== [] : true)) {
                UserSiteAssignmentHistory::query()->create([
                    'user_id' => $user->id,
                    'from_site_id' => count($before['site_ids']) === 1 ? $before['site_ids'][0] : null,
                    'to_site_id' => count($siteIds) === 1 ? $siteIds[0] : null,
                    'from_site_ids' => $before['site_ids'],
                    'to_site_ids' => $siteIds,
                    'changed_by' => $actor->id,
                    'changed_at' => $this->clock->now(),
                    'note' => $siteChangeNote,
                ]);
            }
            if ($reduced) {
                $this->revoker->account($user);
            }
            $after = $this->userSnapshot($user);
            $this->audit->record($context, 'identity.user.saved', $before, [...$after, 'site_change_note' => $siteChangeNote], $user->id);

            return [
                'document_id' => $user->id,
                'version' => $user->version,
                'site_id' => count($siteIds) === 1 ? $siteIds[0] : null,
                'site_ids' => $siteIds,
                'single_site_required' => $singleSiteRequired,
            ];
        }, fn () => $this->access->authorize($actor, 'identity.manage'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function saveRole(User $actor, string $requestKey, array $data, ?string $id = null): array
    {
        $context = new CommandContext($actor->id, 'identity.role.save', $requestKey);

        return $this->runner->run($context, ['id' => $id, 'data' => $data], function () use ($actor, $data, $id, $context): array {
            $this->access->authorize($actor, 'identity.manage');
            $this->allowFields($data, ['code', 'name', 'permission_ids', 'version']);
            $role = $id === null ? new Role : Role::query()->lockForUpdate()->findOrFail($id);
            $validated = Validator::make($data, [
                'code' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_.-]*$/D', Rule::unique('roles', 'code')->ignore($role->id)],
                'name' => ['required', 'string', 'max:160'],
                'permission_ids' => ['present', 'array'], 'permission_ids.*' => ['required', 'uuid', 'distinct', 'exists:permissions,id'],
                'version' => [$id === null ? 'sometimes' : 'required', 'integer', 'min:1'],
            ])->validate();
            $this->checkVersion($role, $validated);
            $before = [...$role->only(['code', 'name', 'version']), 'permission_ids' => $role->exists ? $role->permissions()->pluck('permissions.id')->sort()->values()->all() : []];
            $permissionIds = $validated['permission_ids'];
            unset($validated['permission_ids'], $validated['version']);
            $role->fill($validated)->forceFill(['version' => $role->exists ? $role->version + 1 : 1])->save();
            $role->permissions()->sync($permissionIds);
            if (array_diff($before['permission_ids'], $permissionIds) !== []) {
                foreach ($role->users()->orderBy('users.id')->get() as $user) {
                    $this->revoker->account($user);
                }
            }
            $this->audit->record($context, 'identity.role.saved', $before, [...$role->only(['code', 'name', 'version']), 'permission_ids' => $permissionIds], $role->id);

            return ['document_id' => $role->id, 'version' => $role->version];
        }, fn () => $this->access->authorize($actor, 'identity.manage'));
    }

    /** @return array<string, mixed> */
    private function userSnapshot(User $user): array
    {
        return [
            ...$user->only(['name', 'username', 'email', 'is_active', 'version']),
            'role_ids' => $user->exists ? $user->roles()->pluck('roles.id')->sort()->values()->all() : [],
            'site_ids' => $user->exists ? $user->sites()->pluck('sites.id')->sort()->values()->all() : [],
        ];
    }

    /** @param array<string, mixed> $data */
    private function checkVersion(User|Site|Role $model, array $data): void
    {
        if ($model->exists && $model->version !== (int) $data['version']) {
            throw new DomainError('VERSION_CONFLICT', 'Dữ liệu đã thay đổi. Vui lòng tải lại trước khi lưu.', 409, ['version' => $model->version]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $allowed
     */
    private function allowFields(array $data, array $allowed): void
    {
        if (array_diff(array_keys($data), $allowed) !== []) {
            throw ValidationException::withMessages(['data' => 'Dữ liệu chứa trường không được phép.']);
        }
    }
}
