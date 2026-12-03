<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial;

use App\Models\ReportExport;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Reporting\Financial\Data\FinancialReportKinds;
use Illuminate\Auth\Access\AuthorizationException;

final class FinancialReportAccess
{
    public function __construct(private Access $access, private PaymentRuntime $runtime) {}

    /** @param array<string,mixed> $filters
     * @return array{site_ids:list<string>,mode:string,requirements:list<string>,customer_details:bool,sale_details:bool,cash_details:bool}
     */
    public function scope(User $actor, string $kind, array $filters): array
    {
        $this->runtime->assertFull();
        $requirements = FinancialReportKinds::requirements($kind);
        if (isset($filters['customer_id'])) {
            $requirements[] = 'customers.view';
        }
        if (isset($filters['seller_id'])) {
            $requirements[] = 'sales.view';
        }
        $requirements = array_values(array_unique($requirements));
        $ids = $filters['site_ids'] ?? $this->access->sites($actor, false)->filter(fn (Site $site): bool => collect($requirements)->every(fn (string $permission): bool => $this->access->allows($actor, $permission, $site->id)))->modelKeys();
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_STRING);
        if ($ids === []) {
            throw new AuthorizationException('Bạn chưa được cấp đủ quyền báo cáo tài chính tại điểm nào.');
        }
        $all = fn (string $permission): bool => collect($ids)->every(fn (string $id): bool => $this->access->allows($actor, $permission, $id));
        $customerDetails = $all('customers.view') && in_array($kind, ['pay_revenue', 'pay_collections', 'pay_receivables', 'pay_refunds'], true);
        $saleDetails = $all('sales.view') && in_array($kind, ['pay_revenue', 'pay_collections', 'pay_refunds'], true);
        $cashDetails = $all('cash.view') && in_array($kind, ['pay_collections', 'pay_refunds', 'pay_cash', 'pay_handovers'], true);
        if ($customerDetails) {
            $requirements[] = 'customers.view';
        }
        if ($saleDetails) {
            $requirements[] = 'sales.view';
        }
        if ($cashDetails) {
            $requirements[] = 'cash.view';
        }
        $scope = ['site_ids' => $ids, 'mode' => isset($filters['site_ids']) ? 'SELECTED_SITES' : 'AUTHORIZED_SITES',
            'requirements' => array_values(array_unique($requirements)), 'customer_details' => $customerDetails, 'sale_details' => $saleDetails, 'cash_details' => $cashDetails];
        $this->assertCurrent($actor, $scope);

        return $scope;
    }

    /** @param array<string,mixed> $scope */
    public function assertCurrent(User $actor, array $scope): void
    {
        $this->runtime->assertFull();
        foreach ($scope['site_ids'] as $site) {
            foreach ($scope['requirements'] as $permission) {
                $this->access->authorize($actor, $permission, $site);
            }
        }
    }

    public function export(User $actor, ReportExport $export): void
    {
        $this->runtime->assertFull();
        if ($export->created_by !== $actor->id || ! isset(FinancialReportKinds::LABELS[$export->kind])) {
            throw new AuthorizationException('Bản xuất không thuộc tài khoản hoặc loại báo cáo tài chính này.');
        }
        // Saved requirements preserve the exact fields captured; current kind
        // requirements prevent a damaged/old artifact from weakening admission.
        $required = array_values(array_unique([...FinancialReportKinds::requirements($export->kind), ...$export->permission_requirements]));
        foreach (['customer_details' => 'customers.view', 'sale_details' => 'sales.view', 'cash_details' => 'cash.view'] as $field => $permission) {
            if (($export->result_snapshot['scope'][$field] ?? false) === true) {
                $required[] = $permission;
            }
        }
        $this->assertCurrent($actor, ['site_ids' => $export->scope_site_ids, 'requirements' => $required]);
    }
}
