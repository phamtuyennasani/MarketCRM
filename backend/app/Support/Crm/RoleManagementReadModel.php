<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/** The approved matrix order is presentation; permission identity and scope come from the database. */
final readonly class RoleManagementReadModel
{
    private const int LIMIT = 20000;

    /** Source node_9428342281736177120: exact 12/17/9/17 checkbox order. */
    private const array GROUPS = [
        'administration' => ['title' => 'Quản trị, Danh mục & Báo cáo', 'codes' => [
            'catalog.manage', 'suppliers.manage', 'customers.manage', 'identity.manage', 'stock.market.view', 'periods.manage',
            'catalog.view', 'suppliers.view', 'customers.view', 'customers.create', 'notifications.view', 'reports.view',
        ]],
        'inventory' => ['title' => 'Kho, Giá vốn, Nhập & Điều chuyển', 'codes' => [
            'costs.view', 'costs.manage', 'stock.view', 'inventory.adjust', 'inventory.count', 'opening-balances.manage',
            'purchase-plans.view', 'purchase-plans.manage', 'goods-receipts.view', 'goods-receipts.create',
            'hold.create', 'hold.release', 'wastage.create', 'transfers.view', 'transfers.create', 'transfers.receive', 'transfers.reconcile',
        ]],
        'sales' => ['title' => 'Bán hàng & Ca làm việc', 'codes' => [
            'sales.view', 'sales.create', 'sales.reverse', 'sales.return', 'sales.prices.correct',
            'shifts.view', 'shifts.open', 'shifts.close.request', 'shifts.close',
        ]],
        'finance' => ['title' => 'Tiền, Quỹ & Công nợ', 'codes' => [
            'payments.view', 'payments.receive', 'payments.correct', 'refund.approve', 'refund.pay', 'cash.handover',
            'payments.cutover.manage', 'receivables.initialize', 'receivables.adjust', 'cash.view', 'cash.sources.confirm',
            'cash.sessions.open', 'cash.sessions.fund', 'cash.count', 'cash.count.approve', 'cash.remit', 'cash.handover.resolve',
        ]],
    ];

    private const array DISABLED = ['transfers.create', 'transfers.receive', 'transfers.reconcile'];

    public function __construct(private RoleManagementAccess $access, private ReadSnapshot $snapshots, private Clock $clock) {}

    /**
     * @param  array{role_id:?string}  $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        $this->access->authorize($actor);
        try {
            $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');

            return $this->snapshots->run(function (Connection $db) use ($filters, $asOf): array {
                $catalogQuery = $db->table('permissions');
                $this->bound($db, clone $catalogQuery, 'id');
                $byCode = [];
                $byId = [];
                $globalCount = 0;
                foreach ($catalogQuery->orderBy('code')->orderBy('id')->get(['id', 'code', 'name', 'is_site_scoped']) as $permission) {
                    $disabled = in_array($permission->code, self::DISABLED, true);
                    $row = ['id' => (string) $permission->id, 'code' => (string) $permission->code, 'name' => (string) $permission->name,
                        'is_site_scoped' => (bool) $permission->is_site_scoped, 'disabled' => $disabled,
                        'disabled_reason' => $disabled ? 'Ngừng sử dụng' : null];
                    $byCode[$row['code']] = $row;
                    $byId[$row['id']] = true;
                    if (! $row['is_site_scoped']) {
                        $globalCount++;
                    }
                }
                $groups = [];
                foreach (self::GROUPS as $id => $definition) {
                    $permissions = [];
                    foreach ($definition['codes'] as $code) {
                        if (isset($byCode[$code])) {
                            $permissions[] = $byCode[$code];
                            unset($byCode[$code]);
                        }
                    }
                    $groups[] = ['id' => $id, 'title' => $definition['title'], 'permissions' => $permissions];
                }
                if ($byCode !== []) {
                    $groups[] = ['id' => 'other', 'title' => 'Quyền khác', 'permissions' => array_values($byCode)];
                }
                $selected = null;
                if ($filters['role_id'] !== null) {
                    $role = $db->table('roles')->where('id', $filters['role_id'])->first(['id', 'code', 'name', 'version']);
                    abort_if($role === null, 404);
                    $query = $db->table('role_permission')->where('role_id', $role->id);
                    $this->bound($db, clone $query, 'permission_id');
                    $ids = [];
                    foreach ($query->orderBy('permission_id')->get(['permission_id']) as $assignment) {
                        $id = (string) $assignment->permission_id;
                        if (! isset($byId[$id])) {
                            throw new DomainError('ROLE_MANAGEMENT_SOURCE_INCONSISTENT', 'Vai trò đang tham chiếu quyền không còn trong danh mục. Chưa thể chỉnh sửa dữ liệu này.', 409);
                        }
                        // Includes disabled legacy permissions. Reading the matrix
                        // never removes their stored assignment.
                        $ids[] = $id;
                    }
                    $selected = ['id' => (string) $role->id, 'code' => (string) $role->code, 'name' => (string) $role->name,
                        'version' => (int) $role->version, 'users_count' => $db->table('role_user')->where('role_id', $role->id)->count(),
                        'permission_ids' => $ids];
                }

                return ['as_of' => $asOf, 'filters' => $filters, 'selected' => $selected,
                    'catalog' => ['groups' => $groups, 'total' => count($byId), 'global_count' => $globalCount, 'site_count' => count($byId) - $globalCount]];
            });
        } finally {
            $this->access->authorize($actor);
        }
    }

    /**
     * @param  array{search:string,page:int,selected_id:?string}  $filters
     * @return array<string,mixed>
     */
    public function roles(User $actor, array $filters): array
    {
        $this->access->authorize($actor);
        try {
            return $this->snapshots->run(static function (Connection $db) use ($filters): array {
                $query = $db->table('roles');
                if ($filters['selected_id'] !== null) {
                    $query->where('id', $filters['selected_id']);
                }
                if ($filters['search'] !== '') {
                    $needle = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                    $query->where(static fn (Builder $q): Builder => $q
                        ->whereRaw("CONVERT(`code` USING utf8mb4) LIKE ? ESCAPE '!'", [$needle])
                        ->orWhereRaw("CONVERT(`name` USING utf8mb4) LIKE ? ESCAPE '!'", [$needle]));
                }
                $total = (clone $query)->count();
                $last = max(1, (int) ceil($total / 20));
                $page = min($filters['page'], $last);
                $rows = [];
                foreach ($query->orderBy('code')->orderBy('id')->offset(($page - 1) * 20)->limit(20)->get(['id', 'code', 'name']) as $role) {
                    $rows[] = ['id' => (string) $role->id, 'code' => (string) $role->code, 'name' => (string) $role->name, 'label' => (string) $role->name];
                }

                return ['data' => $rows, 'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 20], 'hasMore' => $page < $last];
            });
        } finally {
            $this->access->authorize($actor);
        }
    }

    private function bound(Connection $db, Builder $query, string $id): void
    {
        if ($db->query()->fromSub($query->reorder()->select($id)->limit(self::LIMIT + 1), 'role_management_limit')->count() > self::LIMIT) {
            throw new DomainError('ROLE_MANAGEMENT_SOURCE_LIMIT', 'Danh mục hoặc phân quyền vai trò vượt giới hạn 20.000 bản ghi.', 422);
        }
    }
}
