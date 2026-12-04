<?php

namespace App\Support\Crm;

use App\Livewire\Reports\Payments\ReportOptions;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Reporting\Financial\Data\FinancialReportKinds;

final class OfficeNavigation
{
    /** @return list<array{label: string, icon: string, active: bool, items: list<array{label: string, route: string, url: string, active: bool}>}> */
    public function groups(User $actor): array
    {
        $grants = app(Access::class)->permissions($actor);
        $can = fn (string $permission) => in_array($permission, $grants['global'], true)
            || collect($grants['sites'])->contains(fn ($permissions) => in_array($permission, $permissions, true));
        $groups = [];
        $group = function (string $label, string $icon, array $items) use (&$groups): void {
            $items = array_values(array_filter($items));
            if ($items !== []) {
                $groups[] = ['label' => $label, 'icon' => $icon, 'active' => collect($items)->contains('active', true), 'items' => $items];
            }
        };
        $item = fn (bool $allowed, string $label, string $route, array $active, array $parameters = []) => $allowed
            ? ['label' => $label, 'route' => $route, 'url' => route($route, $parameters), 'active' => request()->routeIs(...$active)] : null;

        $group('Kho và điều chuyển', 'archive-box', [
            $item($can('stock.view'), 'Tồn kho', 'crm.stock.index', ['crm.stock.index', 'crm.lots.*']),
            $item($can('stock.market.view'), 'Tồn toàn chợ', 'crm.stock.market', ['crm.stock.market']),
            $item($can('opening-balances.manage') || $can('stock.view'), 'Tồn đầu', 'crm.opening.index', ['crm.opening.*']),
            $item($can('stock.view') && $can('shifts.view'), 'Tạm giữ và giải tỏa', 'crm.condition-changes.index', ['crm.condition-changes.*']),
            $item($can('stock.view') && $can('shifts.view'), 'Hao hụt', 'crm.waste.index', ['crm.waste.*']),
            $item($can('stock.view') && $can('shifts.view'), 'Duyệt kiểm kê', 'crm.stock-counts.index', ['crm.stock-counts.*']),
            $item($can('transfers.view'), 'Phiếu điều chuyển', 'crm.transfers.index', ['crm.transfers.*']),
            $item($can('transfers.view'), 'Chênh lệch điều chuyển', 'crm.transfer-discrepancies.index', ['crm.transfer-discrepancies.*']),
        ]);
        $group('Đơn hàng và nhập hàng', 'clipboard-document-list', [
            $item($can('sales.view'), 'Đơn bán', 'crm.sales.index', ['crm.sales.index', 'crm.sales.show']),
            $item($can('sales.view'), 'Phiếu nhận trả', 'crm.returns.index', ['crm.returns.*', 'crm.sales.return']),
            $item($can('sales.view'), 'Đảo đơn và chỉnh giá', 'crm.sale-corrections.index', ['crm.sale-corrections.*', 'crm.sales.void', 'crm.sales.price-correction']),
            $item($can('purchase-plans.view') || $can('goods-receipts.view') || $can('goods-receipts.create'), 'Kế hoạch nhập', 'crm.purchase-plans.index', ['crm.purchase-plans.*']),
            $item($can('goods-receipts.view'), 'Thực nhận hàng', 'crm.goods-receipts.index', ['crm.goods-receipts.*']),
        ]);
        $group('Tiền và công nợ', 'banknotes', [
            $item($can('payments.view'), 'Phiếu thu', 'crm.payment-receipts.index', ['crm.payment-receipts.*']),
            $item($can('payments.view'), 'Sửa phiếu thu', 'crm.settlement-corrections.index', ['crm.settlement-corrections.*']),
            $item($can('payments.view'), 'Tài chính trả và đảo', 'crm.return-financial-resolutions.index', ['crm.return-financial-resolutions.*']),
            $item($can('payments.view'), 'Hoàn tiền đã duyệt', 'crm.refund-obligations.index', ['crm.refund-obligations.*', 'crm.refund-payouts.*']),
            $item($can('payments.view'), 'Công nợ và nợ đầu', 'crm.customer-accounts.index', ['crm.customer-accounts.*', 'crm.opening-receivables.*']),
            $item($can('cash.view'), 'Kiểm đếm quỹ', 'crm.cash-counts.index', ['crm.cash-counts.*']),
            $item($can('cash.view') || $can('cash.handover'), 'Bàn giao tiền', 'crm.cash-handovers.index', ['crm.cash-handovers.*']),
            $item($can('cash.view') || $can('cash.remit'), 'Nộp tiền quản lý', 'crm.cash-fund-movements.index', ['crm.cash-fund-movements.*']),
            $item($can('cash.view'), 'Nguồn tiền đã nhận', 'crm.cash-sources.index', ['crm.cash-sources.*']),
            $item($can('cash.view'), 'Quỹ theo ca', 'crm.cash-sessions.index', ['crm.cash-sessions.*']),
        ]);
        $financialKinds = $can('reports.view') ? app(ReportOptions::class)->kinds($actor) : [];
        $group('Báo cáo', 'chart-bar', [
            $item($can('reports.view') && ($can('sales.view') || $can('stock.view')), 'Hoạt động', 'crm.reports.show', ['crm.reports.show', 'crm.reports.exports.download'], ['kind' => $can('sales.view') ? 'dashboard' : 'stock']),
            $item($financialKinds !== [], 'Tiền và công nợ', 'crm.reports.payments.show', ['crm.reports.payments.*'], ['kind' => $financialKinds !== [] ? array_search(array_key_first($financialKinds), FinancialReportKinds::SLUGS, true) : 'cash']),
            $item($can('costs.view') || $can('costs.manage'), 'Giá nhập theo lô', 'crm.lot-costs.index', ['crm.lot-costs.*']),
        ]);
        $group('Danh mục', 'squares-2x2', [
            $item($can('catalog.view') || $can('catalog.manage'), 'Sản phẩm', 'crm.products.index', ['crm.products.*']),
            $item($can('customers.view') || $can('customers.manage'), 'Khách hàng', 'crm.customers.index', ['crm.customers.*']),
            $item($can('suppliers.view') || $can('suppliers.manage'), 'Nhà cung cấp', 'crm.suppliers.index', ['crm.suppliers.*']),
            $item($can('catalog.view') || $can('catalog.manage'), 'Lý do điều chỉnh', 'crm.reasons.index', ['crm.reasons.*']),
        ]);
        $group('Quản trị', 'cog-6-tooth', [
            $item($can('identity.manage'), 'Điểm bán', 'crm.sites.index', ['crm.sites.*']),
            $item($can('identity.manage'), 'Người dùng', 'crm.users.index', ['crm.users.*']),
            $item($can('identity.manage'), 'Vai trò và quyền', 'crm.roles.index', ['crm.roles.*']),
            $item($can('periods.manage') || $can('shifts.view'), 'Kỳ ca toàn chợ', 'crm.periods.index', ['crm.periods.*']),
            $item($can('shifts.view'), 'Ca tại điểm', 'crm.shifts.index', ['crm.shifts.*']),
            $item($can('payments.cutover.manage'), 'Chuyển sổ tài chính', 'crm.cutovers.index', ['crm.cutovers.*']),
            $item($can('identity.manage'), 'Nhật ký thao tác', 'crm.audit.index', ['crm.audit.*']),
        ]);

        return $groups;
    }
}
