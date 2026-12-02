<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;
use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogKind;
use Illuminate\Auth\Access\AuthorizationException;

class SupplierPolicy
{
    public function __construct(private CatalogAccess $access) {}

    public function viewAny(User $user, ?string $siteId = null): bool
    {
        try {
            $this->access->authorizeView($user, CatalogKind::Suppliers, $siteId);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    public function view(User $user, Supplier $record, ?string $siteId = null): bool
    {
        return $this->viewAny($user, $siteId);
    }

    public function create(User $user, ?string $siteId = null): bool
    {
        return $this->access->canCreate($user, CatalogKind::Suppliers, $siteId);
    }

    public function update(User $user, Supplier $record): bool
    {
        return $this->access->canManage($user, CatalogKind::Suppliers);
    }

    public function delete(User $user, Supplier $record): bool
    {
        return false;
    }
}
