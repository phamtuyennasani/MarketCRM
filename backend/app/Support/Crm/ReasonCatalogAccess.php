<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

/** Reasons are shared metadata; assignments admit readers without owning Reason rows. */
final readonly class ReasonCatalogAccess
{
    public function __construct(private Access $access, private ProductCatalogAccess $navigation) {}

    /** @return array{manage:bool,site_ids:list<string>,catalog_site_ids:list<string>} */
    public function scope(User $actor): array
    {
        $fresh = User::on('mysql')->whereKey($actor->id)->where('is_active', true)->first();
        if ($fresh === null) {
            throw new AuthorizationException('Tài khoản không còn hoạt động.');
        }
        $manage = $this->access->allows($fresh, 'catalog.manage');
        $grants = $this->access->siteAccess($fresh, false);
        $sites = array_map('strval', $grants->sites->modelKeys());
        $catalogSites = array_map('strval', $grants->sitesWith(['catalog.view'])->modelKeys());
        sort($sites, SORT_STRING);
        sort($catalogSites, SORT_STRING);
        if (! $manage && $catalogSites === []) {
            throw new AuthorizationException('Bạn không có quyền xem danh mục lý do.');
        }

        return ['manage' => $manage, 'site_ids' => $sites, 'catalog_site_ids' => $catalogSites];
    }

    public function authorize(User $actor): void
    {
        $this->scope($actor);
    }

    public function authorizeWrite(User $actor): void
    {
        if (! $this->scope($actor)['manage']) {
            throw new AuthorizationException('Bạn không có quyền thay đổi danh mục lý do.');
        }
    }

    /** @param array{manage:bool,site_ids:list<string>,catalog_site_ids:list<string>} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        if ($this->scope($actor) !== $scope) {
            throw new AuthorizationException('Quyền xem danh mục lý do đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** Each other destination keeps its own native admission; no extra module grant gates this page.
     * @return array{navigationKeys:list<string>,siteCount:int,canManageReasons:bool}
     */
    public function pagePermissions(User $actor): array
    {
        $scope = $this->scope($actor);
        try {
            $navigation = $this->navigation->pagePermissions($actor);

            return ['navigationKeys' => array_values(array_unique(['reasons', 'account', ...$navigation['navigationKeys']])),
                'siteCount' => count($scope['site_ids']), 'canManageReasons' => $scope['manage']];
        } finally {
            $this->assertCurrent($actor, $scope);
        }
    }
}
