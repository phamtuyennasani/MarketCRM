<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogKind;
use Illuminate\Auth\Access\AuthorizationException;

class CustomerPolicy
{
    public function __construct(private CatalogAccess $access) {}

    public function viewAny(User $user, ?string $siteId = null): bool
    {
        try {
            $this->access->authorizeView($user, CatalogKind::Customers, $siteId);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    public function view(User $user, Customer $record, ?string $siteId = null): bool
    {
        return $this->viewAny($user, $siteId);
    }

    public function create(User $user, ?string $siteId = null): bool
    {
        return $this->access->canCreate($user, CatalogKind::Customers, $siteId);
    }

    public function update(User $user, Customer $record): bool
    {
        return $this->access->canManage($user, CatalogKind::Customers);
    }

    public function delete(User $user, Customer $record): bool
    {
        return false;
    }
}
