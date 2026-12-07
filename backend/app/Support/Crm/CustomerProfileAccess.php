<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

/** Shared customer metadata and each assigned site's debt have separate grants. */
final readonly class CustomerProfileAccess
{
    public function __construct(private Access $access, private CustomerDebtAccess $navigation) {}

    /** @return array{manage:bool,site_ids:list<string>,customer_site_ids:list<string>,debt_site_ids:list<string>,selected_site_id:?string} */
    public function scope(User $actor, ?string $siteId = null): array
    {
        $fresh = User::on('mysql')->whereKey($actor->id)->where('is_active', true)->first();
        if ($fresh === null) {
            throw new AuthorizationException('Tài khoản không còn hoạt động.');
        }
        $manage = $this->access->allows($fresh, 'customers.manage');
        $grants = $this->access->siteAccess($fresh, false);
        $customerSites = array_map('strval', $grants->sitesWith(['customers.view'])->modelKeys());
        if (! $manage && $customerSites === []) {
            throw new AuthorizationException('Bạn không có quyền xem hồ sơ khách hàng.');
        }
        $sites = array_map('strval', $grants->sites->modelKeys());
        abort_if($siteId !== null && ! in_array($siteId, $sites, true), 404);
        $sites = $siteId === null ? $sites : [$siteId];
        $customerSites = array_values(array_intersect($sites, $customerSites));
        $debtSites = array_values(array_intersect($sites, array_map('strval', $grants->sitesWith(['customers.view', 'payments.view'])->modelKeys())));
        sort($sites, SORT_STRING);
        sort($customerSites, SORT_STRING);
        sort($debtSites, SORT_STRING);

        return ['manage' => $manage, 'site_ids' => $sites, 'customer_site_ids' => $customerSites,
            'debt_site_ids' => $debtSites, 'selected_site_id' => $siteId];
    }

    public function authorize(User $actor): void
    {
        $this->scope($actor);
    }

    public function authorizeWrite(User $actor): void
    {
        if (! $this->scope($actor)['manage']) {
            throw new AuthorizationException('Bạn không có quyền thay đổi hồ sơ khách hàng.');
        }
    }

    /** @param array{manage:bool,site_ids:list<string>,customer_site_ids:list<string>,debt_site_ids:list<string>,selected_site_id:?string} $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        if ($this->scope($actor, $scope['selected_site_id']) !== $scope) {
            throw new AuthorizationException('Quyền xem hồ sơ khách hàng hoặc công nợ đã thay đổi. Vui lòng tải lại.');
        }
    }

    /** @return array{navigationKeys:list<string>,siteCount:int,canManageCustomers:bool} */
    public function pagePermissions(User $actor, ?string $siteId = null): array
    {
        $scope = $this->scope($actor, $siteId);
        try {
            // Each destination retains its own permission alternatives; identity.manage is not an admission gate here.
            $navigation = $this->navigation->pagePermissions($actor);

            return ['navigationKeys' => array_values(array_unique(['customers', 'account', ...$navigation['navigationKeys']])),
                'siteCount' => count($scope['site_ids']), 'canManageCustomers' => $scope['manage']];
        } finally {
            $this->assertCurrent($actor, $scope);
        }
    }
}
