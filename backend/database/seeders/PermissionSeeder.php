<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $global = ['catalog.manage', 'suppliers.manage', 'customers.manage', 'identity.manage', 'stock.market.view', 'periods.manage'];
        $scoped = [
            'catalog.view', 'suppliers.view', 'customers.view', 'customers.create', 'costs.view', 'costs.manage', 'notifications.view',
            'stock.view', 'purchase-plans.view', 'purchase-plans.manage', 'goods-receipts.view', 'goods-receipts.create',
            'sales.view', 'sales.create', 'sales.reverse', 'sales.return', 'sales.prices.correct', 'hold.create', 'hold.release', 'wastage.create',
            'transfers.view', 'transfers.create', 'transfers.receive', 'transfers.reconcile', 'inventory.count', 'inventory.adjust',
            'shifts.view', 'shifts.open', 'shifts.close.request', 'shifts.close', 'opening-balances.manage', 'reports.view',
            'payments.view', 'payments.receive', 'payments.correct', 'refund.approve', 'refund.pay', 'cash.handover',
            'payments.cutover.manage', 'receivables.initialize', 'receivables.adjust',
            'cash.view', 'cash.sources.confirm', 'cash.sessions.open', 'cash.sessions.fund',
            'cash.count', 'cash.count.approve', 'cash.remit', 'cash.handover.resolve',
        ];
        $names = [
            'catalog.view' => 'Xem danh mục', 'catalog.manage' => 'Quản lý danh mục',
            'suppliers.view' => 'Xem nhà cung cấp', 'suppliers.manage' => 'Quản lý nhà cung cấp',
            'customers.view' => 'Xem khách hàng', 'customers.manage' => 'Quản lý khách hàng', 'customers.create' => 'Tạo khách hàng',
            'identity.manage' => 'Quản lý tài khoản, vai trò và điểm', 'stock.market.view' => 'Tra cứu tồn toàn chợ',
            'periods.manage' => 'Quản lý kỳ ca toàn chợ', 'costs.view' => 'Xem giá vốn và lãi gộp', 'costs.manage' => 'Nhập và sửa giá vốn',
            'notifications.view' => 'Xem thông báo', 'stock.view' => 'Xem tồn tại điểm',
            'purchase-plans.view' => 'Xem phiếu nhập dự kiến', 'purchase-plans.manage' => 'Lập và sửa phiếu nhập dự kiến',
            'goods-receipts.view' => 'Xem phiếu thực nhận', 'goods-receipts.create' => 'Xác nhận thực nhận hàng',
            'sales.view' => 'Xem đơn bán', 'sales.create' => 'Bán hàng', 'sales.reverse' => 'Đảo đơn bán nhập sai', 'sales.return' => 'Lập phiếu trả hàng',
            'sales.prices.correct' => 'Xác nhận điều chỉnh giá bán',
            'hold.create' => 'Tạm giữ hàng', 'hold.release' => 'Giải tỏa hàng tạm giữ', 'wastage.create' => 'Ghi nhận hao hụt',
            'transfers.view' => 'Xem điều chuyển', 'transfers.create' => 'Lập và xuất điều chuyển', 'transfers.receive' => 'Nhận điều chuyển',
            'transfers.reconcile' => 'Đối soát chênh lệch điều chuyển', 'inventory.count' => 'Lập kiểm kê', 'inventory.adjust' => 'Điều chỉnh kho',
            'shifts.view' => 'Xem ca làm', 'shifts.open' => 'Mở ca', 'shifts.close.request' => 'Đề nghị chốt ca', 'shifts.close' => 'Xác nhận và chốt ca',
            'opening-balances.manage' => 'Nhập và ghi sổ tồn đầu', 'reports.view' => 'Xem báo cáo tại điểm',
            'payments.view' => 'Xem tiền và công nợ', 'payments.receive' => 'Ghi nhận thu tiền', 'payments.correct' => 'Sửa phiếu thu theo quy trình',
            'refund.approve' => 'Duyệt hồ sơ hoàn tiền', 'refund.pay' => 'Chi hoàn tiền', 'cash.handover' => 'Bàn giao quỹ',
            'payments.cutover.manage' => 'Chuẩn bị chuyển sổ tiền và công nợ',
            'receivables.initialize' => 'Đối chiếu và nhập công nợ đầu',
            'receivables.adjust' => 'Điều chỉnh công nợ có chứng từ',
            'cash.count' => 'Nhập và trình kiểm đếm quỹ', 'cash.count.approve' => 'Duyệt kiểm đếm và chênh lệch quỹ',
            'cash.remit' => 'Giao nhận nộp tiền giữa ca', 'cash.handover.resolve' => 'Xử lý trách nhiệm bàn giao thiếu',
            'cash.view' => 'Xem quỹ tiền mặt', 'cash.sources.confirm' => 'Xác nhận thực nhận nguồn quỹ',
            'cash.sessions.open' => 'Xác nhận tiền đầu ca', 'cash.sessions.fund' => 'Nhận cấp thêm quỹ trong ca',
        ];
        foreach ([...$global, ...$scoped] as $code) {
            Permission::query()->updateOrCreate(['code' => $code], ['name' => $names[$code], 'is_site_scoped' => ! in_array($code, $global, true)]);
        }
        $manager = Role::query()->firstOrCreate(['code' => 'manager'], ['name' => 'Quản lý', 'version' => 1]);
        $leader = Role::query()->firstOrCreate(['code' => 'leader'], ['name' => 'Trưởng điểm', 'version' => 1]);
        $staff = Role::query()->firstOrCreate(['code' => 'staff'], ['name' => 'Nhân viên', 'version' => 1]);
        $basic = ['catalog.view', 'customers.view', 'customers.create', 'notifications.view', 'stock.view', 'stock.market.view', 'goods-receipts.view', 'goods-receipts.create', 'sales.view', 'sales.create', 'sales.return', 'hold.create', 'wastage.create', 'transfers.view', 'transfers.receive', 'inventory.count', 'shifts.view', 'shifts.close.request'];
        $manager->permissions()->sync(Permission::query()->pluck('id'));
        $leader->permissions()->sync(Permission::query()->whereIn('code', [...$basic, 'suppliers.view', 'purchase-plans.view', 'purchase-plans.manage', 'transfers.create', 'reports.view'])->pluck('id'));
        $staff->permissions()->sync(Permission::query()->whereIn('code', $basic)->pluck('id'));
    }
}
