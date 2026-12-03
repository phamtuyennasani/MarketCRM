<?php

declare(strict_types=1);

namespace App\Modules\Reporting;

use App\Models\ReportExport;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

final class ReportingAccess
{
    public function __construct(private Access $access) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function scope(User $actor, string $kind, array $filters): array
    {
        $ids = $filters['site_ids'] ?? $this->access->sites($actor, false)->filter(fn (Site $site): bool => $this->access->allows($actor, 'reports.view', $site->id))->modelKeys();
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_STRING);
        if ($ids === []) {
            throw new AuthorizationException('Bạn chưa được cấp quyền báo cáo tại điểm nào.');
        }
        $requirements = match ($kind) {
            'dashboard', 'sales' => ['reports.view', 'sales.view'],
            'costs' => ['reports.view', 'sales.view', 'stock.view', 'costs.view'],
            'transfers' => ['reports.view', 'stock.view', 'transfers.view'],
            default => ['reports.view', 'stock.view'],
        };
        if (isset($filters['supplier_id'])) {
            $requirements[] = 'suppliers.view';
        }
        if (isset($filters['customer_id'])) {
            $requirements[] = 'customers.view';
        }
        foreach ($ids as $id) {
            foreach ($requirements as $permission) {
                $this->access->authorize($actor, $permission, $id);
            }
        }
        $stock = $kind !== 'sales' && collect($ids)->every(fn (string $id): bool => $this->access->allows($actor, 'stock.view', $id));
        $costs = ($filters['include_costs'] ?? true) && collect($ids)->every(fn (string $id): bool => $this->access->allows($actor, 'costs.view', $id));

        return ['site_ids' => $ids, 'mode' => isset($filters['site_ids']) ? 'SELECTED_SITES' : 'AUTHORIZED_SITES',
            'stock_included' => $stock, 'costs_included' => $costs, 'requirements' => array_values(array_unique($requirements))];
    }

    /** @param array<string, mixed> $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        foreach ($scope['site_ids'] as $site) {
            foreach ($scope['requirements'] as $permission) {
                $this->access->authorize($actor, $permission, $site);
            }
            if ($scope['costs_included']) {
                $this->access->authorize($actor, 'costs.view', $site);
            }
            if ($scope['stock_included']) {
                $this->access->authorize($actor, 'stock.view', $site);
            }
        }
    }

    public function export(User $actor, ReportExport $export): void
    {
        if ($export->created_by !== $actor->id) {
            throw new AuthorizationException('Bản xuất thuộc tài khoản khác.');
        }
        $this->assertCurrent($actor, ['site_ids' => $export->scope_site_ids, 'requirements' => $export->permission_requirements,
            'stock_included' => false, 'costs_included' => $export->costs_included]);
    }
}
