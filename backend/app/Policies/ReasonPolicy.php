<?php

namespace App\Policies;

use App\Models\Reason;
use App\Models\User;
use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogKind;
use Illuminate\Auth\Access\AuthorizationException;

class ReasonPolicy
{
    public function __construct(private CatalogAccess $access) {}

    public function viewAny(User $user, ?string $siteId = null): bool
    {
        try {
            $this->access->authorizeView($user, CatalogKind::Reasons, $siteId);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    public function view(User $user, Reason $record, ?string $siteId = null): bool
    {
        return $this->viewAny($user, $siteId);
    }

    public function create(User $user, ?string $siteId = null): bool
    {
        return $this->access->canCreate($user, CatalogKind::Reasons, $siteId);
    }

    public function update(User $user, Reason $record): bool
    {
        return $this->access->canManage($user, CatalogKind::Reasons);
    }

    public function delete(User $user, Reason $record): bool
    {
        return false;
    }
}
