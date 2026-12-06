<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;

final class Screens
{
    /** @var array<string, list<string>> */
    public const array PERMISSIONS = [
        'sites' => ['identity.manage'], 'users' => ['identity.manage'], 'roles' => ['identity.manage'],
        'products' => ['catalog.manage', 'catalog.view'], 'reasons' => ['catalog.manage', 'catalog.view'],
        'suppliers' => ['suppliers.manage', 'suppliers.view'], 'customers' => ['customers.manage', 'customers.view'],
    ];

    /** @var array<string, string> */
    public const array CREATE = ['sites' => 'identity.manage', 'users' => 'identity.manage', 'roles' => 'identity.manage', 'products' => 'catalog.manage', 'reasons' => 'catalog.manage', 'suppliers' => 'suppliers.manage', 'customers' => 'customers.manage'];

    /** @return list<string> */
    public function navigation(User $actor, Access $access): array
    {
        $scope = $access->siteAccess($actor, activeOnly: false);
        $allowed = [];
        foreach (self::PERMISSIONS as $screen => $permissions) {
            foreach ($permissions as $permission) {
                if ($scope->allows($permission) || $scope->sitesWith([$permission])->isNotEmpty()) {
                    $allowed[] = $screen;
                    break;
                }
            }
        }

        return $allowed;
    }
}
