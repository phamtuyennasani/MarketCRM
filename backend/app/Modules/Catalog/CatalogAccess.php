<?php

namespace App\Modules\Catalog;

use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

final class CatalogAccess
{
    public function __construct(private Access $access) {}

    public function canManage(User $user, CatalogKind $kind): bool
    {
        return $this->access->allows($user, $kind->managePermission());
    }

    public function authorizeView(User $user, CatalogKind $kind, ?string $siteId): void
    {
        if ($this->canManage($user, $kind)) {
            return;
        }
        if ($siteId === null || ! Str::isUuid($siteId)) {
            throw new AuthorizationException('Hãy chọn điểm làm việc được phân công.');
        }
        $this->access->authorize($user, $kind->viewPermission(), $siteId);
    }

    public function canCreate(User $user, CatalogKind $kind, ?string $siteId): bool
    {
        return $this->canManage($user, $kind)
            || ($kind === CatalogKind::Customers && $siteId !== null && Site::query()->whereKey($siteId)->where('is_active', true)->exists() && $this->access->allows($user, 'customers.create', $siteId));
    }

    public function authorizeWrite(User $user, CatalogKind $kind, bool $creating, ?string $siteId): void
    {
        if ($this->canManage($user, $kind) || ($creating && $this->canCreate($user, $kind, $siteId))) {
            return;
        }
        throw new AuthorizationException('Bạn không có quyền thay đổi danh mục này.');
    }

    public function authorizeResult(User $user, CatalogKind $kind, bool $creating, ?string $siteId): void
    {
        if ($this->canManage($user, $kind)) {
            return;
        }
        if ($siteId !== null) {
            if ($this->access->allows($user, $kind->viewPermission(), $siteId)
                || ($creating && $this->canCreate($user, $kind, $siteId))) {
                return;
            }
        } else {
            // A global catalog remains the same shared source when management permission is revoked.
            foreach ($this->access->sites($user, false) as $site) {
                if ($this->access->allows($user, $kind->viewPermission(), $site->id)) {
                    return;
                }
            }
        }
        throw new AuthorizationException('Bạn không còn quyền xem kết quả yêu cầu này.');
    }
}
