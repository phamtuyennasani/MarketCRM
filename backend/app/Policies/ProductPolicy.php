<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;
use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogKind;
use Illuminate\Auth\Access\AuthorizationException;

class ProductPolicy
{
    public function __construct(private CatalogAccess $access) {}

    public function viewAny(User $user, ?string $siteId = null): bool
    {
        try {
            $this->access->authorizeView($user, CatalogKind::Products, $siteId);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    public function view(User $user, Product $record, ?string $siteId = null): bool
    {
        return $this->viewAny($user, $siteId);
    }

    public function create(User $user, ?string $siteId = null): bool
    {
        return $this->access->canCreate($user, CatalogKind::Products, $siteId);
    }

    public function update(User $user, Product $record): bool
    {
        return $this->access->canManage($user, CatalogKind::Products);
    }

    public function delete(User $user, Product $record): bool
    {
        return false;
    }
}
