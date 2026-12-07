<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\Attachment;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Policies\AttachmentPolicy;
use Illuminate\Auth\Access\AuthorizationException;

/** A shared catalog has no Product/site ownership; assigned read grants only admit its reader. */
final readonly class ProductManagementAccess
{
    public function __construct(private Access $access, private ProductCatalogAccess $navigation, private AttachmentPolicy $images) {}

    /** @return array{manage:bool,site_ids:list<string>,catalog_site_ids:list<string>} */
    public function scope(User $actor): array
    {
        $fresh = $this->activeActor($actor);
        $manage = $this->access->allows($fresh, 'catalog.manage');
        $grants = $this->access->siteAccess($fresh, false);
        $sites = array_map('strval', $grants->sites->modelKeys());
        $catalogSites = array_map('strval', $grants->sitesWith(['catalog.view'])->modelKeys());
        sort($sites, SORT_STRING);
        sort($catalogSites, SORT_STRING);
        if (! $manage && $catalogSites === []) {
            throw new AuthorizationException('Bạn không có quyền xem danh mục sản phẩm.');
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
            throw new AuthorizationException('Bạn không có quyền thay đổi danh mục sản phẩm.');
        }
    }

    /** @param array{manage:bool,site_ids:list<string>,catalog_site_ids:list<string>} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        if ($this->scope($actor) !== $scope) {
            throw new AuthorizationException('Quyền xem danh mục sản phẩm đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** Fresh native policy admission, before callers open an attachment stream. This never returns private metadata. */
    public function authorizeImageRead(User $actor, Attachment $attachment): void
    {
        $fresh = $this->activeActor($actor);
        $current = Attachment::on('mysql')->find($attachment->id);
        if ($current !== null) {
            if ($this->images->view($fresh, $current)) {
                return;
            }
            foreach ($this->access->siteAccess($fresh, false)->sitesWith(['catalog.view']) as $site) {
                if ($this->images->view($fresh, $current, $site->id)) {
                    return;
                }
            }
        }
        throw new AuthorizationException('Bạn không còn quyền xem ảnh sản phẩm này.');
    }

    /** @return array{navigationKeys:list<string>,siteCount:int,canManageProducts:bool} */
    public function pagePermissions(User $actor): array
    {
        $scope = $this->scope($actor);
        try {
            $navigation = $this->navigation->pagePermissions($actor);

            return ['navigationKeys' => array_values(array_unique(['products', 'account', ...$navigation['navigationKeys']])),
                'siteCount' => count($scope['site_ids']), 'canManageProducts' => $scope['manage']];
        } finally {
            $this->assertCurrent($actor, $scope);
        }
    }

    private function activeActor(User $actor): User
    {
        $fresh = User::on('mysql')->whereKey($actor->id)->where('is_active', true)->first();
        if ($fresh === null) {
            throw new AuthorizationException('Tài khoản không còn hoạt động.');
        }

        return $fresh;
    }
}
