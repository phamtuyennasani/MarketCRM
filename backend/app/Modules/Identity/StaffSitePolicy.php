<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class StaffSitePolicy
{
    /** @var list<string> */
    public const array SINGLE_SITE_ROLE_CODES = ['staff', 'leader'];

    /** @var list<string> */
    public const array STALL_OPERATION_PERMISSIONS = [
        'sales.create',
        'sales.return',
        'goods-receipts.create',
        'inventory.count',
        'shifts.open',
        'shifts.close.request',
        'shifts.close',
        'payments.receive',
        'refund.pay',
        'cash.sources.confirm',
        'cash.sessions.open',
        'cash.sessions.fund',
        'cash.count',
        'cash.handover',
        'cash.remit',
        'wastage.create',
        'hold.create',
        'hold.release',
    ];

    /**
     * Staff/leader roles are always single-site, even if combined with another role.
     * Custom non-admin roles carrying stall operation permissions are also single-site.
     *
     * @param  list<string>  $roleIds
     */
    public function requiresSingleSiteForRoles(array $roleIds): bool
    {
        if ($roleIds === []) {
            return false;
        }
        $roles = Role::query()->whereIn('id', $roleIds)->get(['id', 'code']);
        foreach ($roles as $role) {
            if (in_array(strtolower($role->code), self::SINGLE_SITE_ROLE_CODES, true)) {
                return true;
            }
        }
        $codes = Permission::query()
            ->whereHas('roles', fn (Builder $query) => $query->whereIn('roles.id', $roleIds))
            ->pluck('code')
            ->all();
        if (in_array('identity.manage', $codes, true)) {
            return false;
        }

        return array_intersect($codes, self::STALL_OPERATION_PERMISSIONS) !== [];
    }

    public function requiresSingleSiteForUser(User $user): bool
    {
        $roleIds = array_values(array_map('strval', $user->roles()->pluck('roles.id')->all()));

        return $this->requiresSingleSiteForRoles($roleIds);
    }

    public function isStallOperationPermission(string $permission): bool
    {
        return in_array($permission, self::STALL_OPERATION_PERMISSIONS, true);
    }
}
