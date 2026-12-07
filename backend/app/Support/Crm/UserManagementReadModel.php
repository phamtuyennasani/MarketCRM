<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Models\UserSiteAssignmentHistory;
use App\Modules\Identity\StaffSitePolicy;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use Closure;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;
use stdClass;
use Throwable;

/** Global identity metadata; no credentials, tokens or invented historical roles. */
final readonly class UserManagementReadModel
{
    private const int LIMIT = 20000;

    public function __construct(private UserManagementAccess $access, private ReadSnapshot $snapshots, private Clock $clock) {}

    /**
     * @param  array{user_id:?string,history_page:int}  $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');

        return $this->guarded($actor, function (Connection $db) use ($filters, $asOf): array {
            $selected = null;
            $rows = [];
            $total = 0;
            $page = 1;
            $last = 1;
            if ($filters['user_id'] !== null) {
                $user = $db->table('users')->where('id', $filters['user_id'])
                    ->first(['id', 'name', 'username', 'email', 'is_active', 'version']);
                abort_if($user === null, 404);
                $roleQuery = $db->table('roles')->join('role_user', 'role_user.role_id', '=', 'roles.id')->where('role_user.user_id', $user->id);
                $siteQuery = $db->table('user_sites')->where('user_id', $user->id);
                $historyQuery = $db->table('user_site_assignment_histories')->where('user_id', $user->id);
                $this->bound($db, clone $roleQuery, 'roles.id');
                $this->bound($db, clone $siteQuery, 'site_id');
                $total = $this->bound($db, clone $historyQuery, 'id');
                $roles = [];
                $roleIds = [];
                foreach ($roleQuery->orderBy('roles.code')->orderBy('roles.id')->get(['roles.id', 'roles.code', 'roles.name']) as $role) {
                    $roles[] = $this->role($role);
                    $roleIds[] = (string) $role->id;
                }
                $siteIds = [];
                foreach ($siteQuery->orderBy('site_id')->get(['site_id']) as $assignment) {
                    $siteIds[] = (string) $assignment->site_id;
                }
                $last = max(1, (int) ceil($total / 2));
                $page = min($filters['history_page'], $last);
                $histories = UserSiteAssignmentHistory::on($db->getName())->where('user_id', $user->id)
                    ->orderByDesc('changed_at')->orderByDesc('id')->offset(($page - 1) * 2)->limit(2)->get();
                $neededSites = $siteIds;
                $actorIds = [];
                foreach ($histories as $history) {
                    array_push($neededSites, ...$history->from_site_ids, ...$history->to_site_ids);
                    $actorIds[] = $history->changed_by;
                }
                $neededSites = array_values(array_unique($neededSites));
                if (count($neededSites) > self::LIMIT) {
                    $this->limit();
                }
                $siteMap = [];
                if ($neededSites !== []) {
                    foreach ($db->table('sites')->whereIn('id', $neededSites)->get(['id', 'code', 'name', 'is_active']) as $site) {
                        $siteMap[(string) $site->id] = $this->site($site);
                    }
                }
                $actors = [];
                if ($actorIds !== []) {
                    foreach ($db->table('users')->whereIn('id', array_values(array_unique($actorIds)))->get(['id', 'name']) as $changer) {
                        $actors[(string) $changer->id] = ['id' => (string) $changer->id, 'name' => (string) $changer->name];
                    }
                }
                $selected = ['id' => (string) $user->id, 'name' => (string) $user->name,
                    'username' => $user->username === null ? null : (string) $user->username, 'email' => (string) $user->email,
                    'is_active' => (bool) $user->is_active, 'version' => (int) $user->version,
                    'single_site_required' => $this->singleSite($db, $roleIds), 'roles' => $roles, 'sites' => $this->sitesForIds($siteIds, $siteMap)];
                foreach ($histories as $history) {
                    $rows[] = ['id' => $history->id, 'from_sites' => $this->sitesForIds($history->from_site_ids, $siteMap),
                        'to_sites' => $this->sitesForIds($history->to_site_ids, $siteMap), 'changed_by' => $actors[$history->changed_by] ?? null,
                        'changed_at' => $history->changed_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'note' => $history->note];
                }
            }

            return ['as_of' => $asOf, 'filters' => [...$filters, 'history_page' => $page], 'selected' => $selected,
                'history' => ['rows' => $rows, 'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 2]]];
        });
    }

    /**
     * @param  array{search:string,page:int,selected_id:?string}  $filters
     * @return array<string,mixed>
     */
    public function users(User $actor, array $filters): array
    {
        return $this->lookup($actor, $filters, 'users', ['name', 'username', 'email'], ['name', 'id']);
    }

    /**
     * @param  array{search:string,page:int,selected_id:?string}  $filters
     * @return array<string,mixed>
     */
    public function sites(User $actor, array $filters): array
    {
        return $this->lookup($actor, $filters, 'sites', ['code', 'name'], ['code', 'id']);
    }

    /**
     * @param  array{search:string,page:int,selected_id:?string}  $filters
     * @return array<string,mixed>
     */
    public function roles(User $actor, array $filters): array
    {
        return $this->lookup($actor, $filters, 'roles', ['code', 'name'], ['code', 'id']);
    }

    /**
     * @param  array<string,mixed>  $body
     * @return array{single_site_required:bool}
     */
    public function policy(User $actor, array $body): array
    {
        return $this->guarded($actor, function (Connection $db) use ($body): array {
            if (array_diff(array_keys($body), ['role_ids']) !== []) {
                throw ValidationException::withMessages(['role_ids' => 'Chỉ gửi danh sách vai trò cần kiểm tra.']);
            }
            $values = Validator::make($body, ['role_ids' => ['present', 'array', 'max:20000'], 'role_ids.*' => ['required', 'uuid', 'distinct']])->validate();
            $ids = [];
            foreach ($values['role_ids'] as $id) {
                $ids[] = strtolower($id);
            }
            if (count(array_unique($ids)) !== count($ids) || $db->table('roles')->whereIn('id', $ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['role_ids' => 'Vai trò đã chọn không còn tồn tại hoặc bị trùng.']);
            }

            return ['single_site_required' => $this->singleSite($db, $ids)];
        });
    }

    /**
     * @param  list<string>  $roleIds
     */
    private function singleSite(Connection $db, array $roleIds): bool
    {
        if ($roleIds === []) {
            return false;
        }
        foreach ($db->table('roles')->whereIn('id', $roleIds)->get(['code']) as $role) {
            if (in_array(strtolower((string) $role->code), StaffSitePolicy::SINGLE_SITE_ROLE_CODES, true)) {
                return true;
            }
        }
        $query = $db->table('role_permission')->join('permissions', 'permissions.id', '=', 'role_permission.permission_id')->whereIn('role_permission.role_id', $roleIds);
        $this->bound($db, clone $query, 'permissions.id');
        $codes = [];
        foreach ($query->get(['permissions.code']) as $permission) {
            $codes[] = (string) $permission->code;
        }
        if (in_array('identity.manage', $codes, true)) {
            return false;
        }

        return array_intersect($codes, StaffSitePolicy::STALL_OPERATION_PERMISSIONS) !== [];
    }

    /**
     * @param  array{search:string,page:int,selected_id:?string}  $filters
     * @param  list<string>  $searchColumns
     * @param  list<string>  $orderColumns
     * @return array<string,mixed>
     */
    private function lookup(User $actor, array $filters, string $table, array $searchColumns, array $orderColumns): array
    {
        return $this->guarded($actor, function (Connection $db) use ($filters, $table, $searchColumns, $orderColumns): array {
            $query = $db->table($table);
            if ($filters['selected_id'] !== null) {
                $query->where('id', $filters['selected_id']);
            }
            if ($filters['search'] !== '') {
                $needle = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $query->where(static function (Builder $q) use ($searchColumns, $needle): void {
                    foreach ($searchColumns as $column) {
                        $sql = match ($column) {
                            'name' => "CONVERT(`name` USING utf8mb4) LIKE ? ESCAPE '!'",
                            'username' => "CONVERT(`username` USING utf8mb4) LIKE ? ESCAPE '!'",
                            'email' => "CONVERT(`email` USING utf8mb4) LIKE ? ESCAPE '!'",
                            'code' => "CONVERT(`code` USING utf8mb4) LIKE ? ESCAPE '!'",
                            default => throw new LogicException('Unsupported user-management search column.'),
                        };
                        $q->orWhereRaw($sql, [$needle]);
                    }
                });
            }
            $total = (clone $query)->count();
            $last = max(1, (int) ceil($total / 20));
            $page = min($filters['page'], $last);
            foreach ($orderColumns as $column) {
                $query->orderBy($column);
            }
            $columns = $table === 'users' ? ['id', 'name', 'username'] : ['id', 'code', 'name'];
            if ($table === 'sites') {
                $columns[] = 'is_active';
            }
            $data = [];
            foreach ($query->offset(($page - 1) * 20)->limit(20)->get($columns) as $row) {
                $data[] = match ($table) {
                    'roles' => $this->role($row),
                    'sites' => $this->site($row),
                    default => ['id' => (string) $row->id, 'label' => (string) $row->name.($row->username === null ? '' : ' · '.$row->username)],
                };
            }

            return ['data' => $data, 'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 20], 'hasMore' => $page < $last];
        });
    }

    /** @return array{id:string,code:string,name:string,label:string} */
    private function role(stdClass $row): array
    {
        return ['id' => (string) $row->id, 'code' => (string) $row->code, 'name' => (string) $row->name, 'label' => (string) $row->name];
    }

    /** @return array{id:string,code:string,name:string,label:string,is_active:bool} */
    private function site(stdClass $row): array
    {
        return [...$this->role($row), 'is_active' => (bool) $row->is_active];
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string,array{id:string,code:string,name:string,label:string,is_active:bool}>  $sites
     * @return list<array{id:string,code:string,name:string,label:string,is_active:bool}>
     */
    private function sitesForIds(array $ids, array $sites): array
    {
        $rows = [];
        foreach ($ids as $id) {
            // A historical ID remains visible even if its catalog label is gone.
            $rows[] = $sites[$id] ?? ['id' => $id, 'code' => $id, 'name' => $id, 'label' => $id, 'is_active' => false];
        }

        return $rows;
    }

    private function bound(Connection $db, Builder $query, string $id): int
    {
        $count = $db->query()->fromSub($query->reorder()->select($id)->limit(self::LIMIT + 1), 'user_management_limit')->count();
        if ($count > self::LIMIT) {
            $this->limit();
        }

        return $count;
    }

    private function limit(): never
    {
        throw new DomainError('USER_MANAGEMENT_SOURCE_LIMIT', 'Dữ liệu phân quyền hoặc lịch sử tài khoản vượt giới hạn 20.000 bản ghi.', 422);
    }

    /**
     * @template T
     *
     * @param  Closure(Connection):T  $read
     * @return T
     */
    private function guarded(User $actor, Closure $read): mixed
    {
        $this->access->authorize($actor);
        try {
            $result = $this->snapshots->run($read);
        } catch (Throwable $error) {
            $this->access->authorize($actor);
            throw $error;
        }
        $this->access->authorize($actor);

        return $result;
    }
}
