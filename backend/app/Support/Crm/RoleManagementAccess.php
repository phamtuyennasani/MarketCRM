<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

/** Global role administration never depends on the actor's stall assignments. */
final readonly class RoleManagementAccess
{
    public function __construct(private Access $access, private SiteManagementAccess $navigation) {}

    public function authorize(User $actor): void
    {
        $fresh = User::on('mysql')->whereKey($actor->id)->where('is_active', true)->first();
        if ($fresh === null) {
            throw new AuthorizationException('Tài khoản không còn hoạt động.');
        }
        $this->access->authorize($fresh, 'identity.manage');
    }

    /** @return array{navigationKeys:list<string>,siteCount:int} */
    public function pagePermissions(User $actor): array
    {
        $this->authorize($actor);
        $result = $this->navigation->pagePermissions($actor);
        $this->authorize($actor);

        return $result;
    }
}
