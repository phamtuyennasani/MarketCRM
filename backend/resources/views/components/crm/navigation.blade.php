@php
    $access = app(\App\Modules\Identity\Access::class);
    $actor = auth()->user();
    $grants = $access->permissions($actor);
    $can = fn(string $permission) => in_array($permission, $grants['global'], true)
        || collect($grants['sites'])->contains(fn($permissions) => in_array($permission, $permissions, true));
@endphp
@if($can('periods.manage') || $can('shifts.view'))
<flux:sidebar.group heading="Kỳ và ca" class="mt-6 grid">
    <flux:sidebar.item icon="calendar-days" :href="route('crm.periods.index')" :current="request()->routeIs('crm.periods.*')" wire:navigate>Kỳ ca toàn chợ</flux:sidebar.item>
    @if($can('shifts.view'))<flux:sidebar.item icon="clock" :href="route('crm.shifts.index')" :current="request()->routeIs('crm.shifts.*')" wire:navigate>Ca tại điểm</flux:sidebar.item>@endif
</flux:sidebar.group>
@endif
@if($can('opening-balances.manage') || $can('stock.view') || $can('stock.market.view'))
<flux:sidebar.group heading="Kho hàng" class="mt-6 grid">
    @if($can('opening-balances.manage') || $can('stock.view'))<flux:sidebar.item icon="clipboard-document-check" :href="route('crm.opening.index')" :current="request()->routeIs('crm.opening.*')" wire:navigate>Tồn đầu</flux:sidebar.item>@endif
    @if($can('stock.view'))<flux:sidebar.item icon="archive-box" :href="route('crm.stock.index')" :current="request()->routeIs('crm.stock.index','crm.lots.*')" wire:navigate>Tồn và lịch sử kho</flux:sidebar.item>@endif
    @if($can('stock.view') && $can('shifts.view'))
        <flux:sidebar.item icon="pause-circle" :href="route('crm.condition-changes.index')" :current="request()->routeIs('crm.condition-changes.*')" wire:navigate>Tạm giữ và giải tỏa</flux:sidebar.item>
        <flux:sidebar.item icon="minus-circle" :href="route('crm.waste.index')" :current="request()->routeIs('crm.waste.*')" wire:navigate>Hao hụt</flux:sidebar.item>
        <flux:sidebar.item icon="scale" :href="route('crm.stock-counts.index')" :current="request()->routeIs('crm.stock-counts.*')" wire:navigate>Kiểm kê và chốt kho</flux:sidebar.item>
    @endif
    @if($can('stock.market.view'))<flux:sidebar.item icon="building-storefront" :href="route('crm.stock.market')" :current="request()->routeIs('crm.stock.market')" wire:navigate>Tồn toàn chợ</flux:sidebar.item>@endif
</flux:sidebar.group>
@endif
@if($can('sales.view') || $can('sales.create'))
<flux:sidebar.group heading="Bán hàng" class="mt-6 grid">
    @if($can('sales.view'))<flux:sidebar.item icon="shopping-bag" :href="route('crm.sales.index')" :current="request()->routeIs('crm.sales.index','crm.sales.show')" wire:navigate>Đơn bán</flux:sidebar.item>@endif
    @if($can('sales.create'))<flux:sidebar.item icon="plus-circle" :href="route('crm.sales.create')" :current="request()->routeIs('crm.sales.create')" wire:navigate>Bán hàng</flux:sidebar.item>@endif
    @if($can('sales.view'))<flux:sidebar.item icon="arrow-uturn-left" :href="route('crm.returns.index')" :current="request()->routeIs('crm.returns.*','crm.sales.return')" wire:navigate>Phiếu nhận trả</flux:sidebar.item>
    <flux:sidebar.item icon="adjustments-horizontal" :href="route('crm.sale-corrections.index')" :current="request()->routeIs('crm.sale-corrections.*','crm.sales.void','crm.sales.price-correction')" wire:navigate>Đảo đơn và chỉnh giá</flux:sidebar.item>@endif
</flux:sidebar.group>
@endif
@if($can('transfers.view'))
<flux:sidebar.group heading="Điều chuyển" class="mt-6 grid">
    <flux:sidebar.item icon="arrows-right-left" :href="route('crm.transfers.index')" :current="request()->routeIs('crm.transfers.*')" wire:navigate>Chuyển đi và nhận đến</flux:sidebar.item>
    <flux:sidebar.item icon="exclamation-triangle" :href="route('crm.transfer-discrepancies.index')" :current="request()->routeIs('crm.transfer-discrepancies.*')" wire:navigate>Thiếu và thừa cần đối chiếu</flux:sidebar.item>
</flux:sidebar.group>
@endif
@if($can('purchase-plans.view') || $can('goods-receipts.view') || $can('goods-receipts.create'))
<flux:sidebar.group heading="Nhập hàng" class="mt-6 grid">
    <flux:sidebar.item icon="truck" :href="route('crm.purchase-plans.index')" :current="request()->routeIs('crm.purchase-plans.*')" wire:navigate>Phiếu dự kiến</flux:sidebar.item>
    @if($can('goods-receipts.view'))<flux:sidebar.item icon="clipboard-document-check" :href="route('crm.goods-receipts.index')" :current="request()->routeIs('crm.goods-receipts.*')" wire:navigate>Thực nhận hàng</flux:sidebar.item>@endif
</flux:sidebar.group>
@endif
@if($can('catalog.view') || $can('catalog.manage') || $can('suppliers.view') || $can('suppliers.manage') || $can('customers.view') || $can('customers.manage'))
<flux:sidebar.group heading="Danh mục" class="mt-6 grid">
    @if($can('catalog.view') || $can('catalog.manage'))
        <flux:sidebar.item icon="squares-2x2" :href="route('crm.products.index')" :current="request()->routeIs('crm.products.*')" wire:navigate>Sản phẩm</flux:sidebar.item>
        <flux:sidebar.item icon="clipboard-document-list" :href="route('crm.reasons.index')" :current="request()->routeIs('crm.reasons.*')" wire:navigate>Lý do điều chỉnh</flux:sidebar.item>
    @endif
    @if($can('suppliers.view') || $can('suppliers.manage'))<flux:sidebar.item icon="truck" :href="route('crm.suppliers.index')" :current="request()->routeIs('crm.suppliers.*')" wire:navigate>Nhà cung cấp</flux:sidebar.item>@endif
    @if($can('customers.view') || $can('customers.manage'))<flux:sidebar.item icon="user-group" :href="route('crm.customers.index')" :current="request()->routeIs('crm.customers.*')" wire:navigate>Khách hàng</flux:sidebar.item>@endif
</flux:sidebar.group>
@endif
@if($can('notifications.view'))
    <flux:sidebar.group heading="Công việc" class="mt-6 grid"><flux:sidebar.item icon="bell" :href="route('crm.notifications.index')" :current="request()->routeIs('crm.notifications.*','crm.notification-preferences')" wire:navigate>Hộp thư</flux:sidebar.item></flux:sidebar.group>
@endif
@if($can('costs.view') || $can('costs.manage') || $can('reports.view'))
    <flux:sidebar.group heading="Giá nhập và báo cáo" class="mt-6 grid">
        @if($can('costs.view') || $can('costs.manage'))
            <flux:sidebar.item icon="currency-dollar" :href="route('crm.lot-costs.index')" :current="request()->routeIs('crm.lot-costs.*')" wire:navigate>Giá nhập theo lô</flux:sidebar.item>
        @endif
        @if($can('reports.view') && ($can('sales.view') || $can('stock.view')))
            <flux:sidebar.item icon="chart-bar" :href="route('crm.reports.show', $can('sales.view') ? 'dashboard' : 'stock')" :current="request()->routeIs('crm.reports.show','crm.reports.exports.download')" wire:navigate>Báo cáo hoạt động</flux:sidebar.item>
        @endif
        @if(config('crm.schema_profile') === 'full' && $can('reports.view'))
            @php($financialKinds = app(\App\Livewire\Reports\Payments\ReportOptions::class)->kinds($actor))
            @if($financialKinds !== [])
                <flux:sidebar.item icon="banknotes" :href="route('crm.reports.payments.show', array_search(array_key_first($financialKinds), \App\Modules\Reporting\Financial\Data\FinancialReportKinds::SLUGS, true))" :current="request()->routeIs('crm.reports.payments.*')" wire:navigate>Báo cáo tiền và công nợ</flux:sidebar.item>
            @endif
        @endif
    </flux:sidebar.group>
@endif
@if(config('crm.schema_profile')==='full' && ($can('payments.view') || $can('cash.view') || $can('cash.handover') || $can('cash.remit')))
    <flux:sidebar.group heading="Công nợ và tiền mặt" class="mt-6 grid">
        @if($can('cash.view'))
        <flux:sidebar.item icon="scale" :href="route('crm.cash-counts.index')" :current="request()->routeIs('crm.cash-counts.*')" wire:navigate>Kiểm đếm quỹ</flux:sidebar.item>
        @endif
        @if($can('cash.view') || $can('cash.handover'))
        <flux:sidebar.item icon="arrows-right-left" :href="route('crm.cash-handovers.index')" :current="request()->routeIs('crm.cash-handovers.*')" wire:navigate>Bàn giao tiền</flux:sidebar.item>
        @endif
        @if($can('cash.view') || $can('cash.remit'))
        <flux:sidebar.item icon="banknotes" :href="route('crm.cash-fund-movements.index')" :current="request()->routeIs('crm.cash-fund-movements.*')" wire:navigate>Nộp tiền quản lý</flux:sidebar.item>
        @endif

        @if($can('payments.view'))<flux:sidebar.item icon="document-magnifying-glass" :href="route('crm.payment-receipts.index')" :current="request()->routeIs('crm.payment-receipts.*')" wire:navigate>Phiếu thu</flux:sidebar.item>@endif
        @if($can('payments.view'))<flux:sidebar.item icon="pencil-square" :href="route('crm.settlement-corrections.index')" :current="request()->routeIs('crm.settlement-corrections.*')" wire:navigate>Sửa phiếu thu</flux:sidebar.item>@endif
        @if($can('payments.view'))<flux:sidebar.item icon="clipboard-document-check" :href="route('crm.return-financial-resolutions.index')" :current="request()->routeIs('crm.return-financial-resolutions.*')" wire:navigate>Tài chính trả và đảo</flux:sidebar.item><flux:sidebar.item icon="arrow-uturn-left" :href="route('crm.refund-obligations.index')" :current="request()->routeIs('crm.refund-obligations.*','crm.refund-payouts.*')" wire:navigate>Hoàn tiền đã duyệt</flux:sidebar.item>@endif
        @if($can('payments.receive') && $can('payments.view'))<flux:sidebar.item icon="banknotes" :href="route('crm.debt-collections.create')" :current="request()->routeIs('crm.debt-collections.*')" wire:navigate>Thu nợ riêng</flux:sidebar.item>@endif
        @if($can('payments.view'))<flux:sidebar.item icon="book-open" :href="route('crm.customer-accounts.index')" :current="request()->routeIs('crm.customer-accounts.*','crm.opening-receivables.*')" wire:navigate>Công nợ và nợ đầu</flux:sidebar.item>@endif
        @if($can('cash.view'))<flux:sidebar.item icon="banknotes" :href="route('crm.cash-sources.index')" :current="request()->routeIs('crm.cash-sources.*')" wire:navigate>Nguồn tiền đã nhận</flux:sidebar.item><flux:sidebar.item icon="wallet" :href="route('crm.cash-sessions.index')" :current="request()->routeIs('crm.cash-sessions.*')" wire:navigate>Quỹ theo ca</flux:sidebar.item>@endif
    </flux:sidebar.group>
@endif
@if($can('identity.manage'))
    <flux:sidebar.group heading="Quản trị" class="mt-6 grid">
        <flux:sidebar.item icon="building-storefront" :href="route('crm.sites.index')" :current="request()->routeIs('crm.sites.*')" wire:navigate>Điểm bán</flux:sidebar.item>
        <flux:sidebar.item icon="users" :href="route('crm.users.index')" :current="request()->routeIs('crm.users.*')" wire:navigate>Người dùng</flux:sidebar.item>
        <flux:sidebar.item icon="key" :href="route('crm.roles.index')" :current="request()->routeIs('crm.roles.*')" wire:navigate>Vai trò và quyền</flux:sidebar.item>
        <flux:sidebar.item icon="document-magnifying-glass" :href="route('crm.audit.index')" :current="request()->routeIs('crm.audit.*')" wire:navigate>Nhật ký thao tác</flux:sidebar.item>
    </flux:sidebar.group>
@endif
@if(config('crm.schema_profile') === 'full' && $can('payments.cutover.manage'))
    <flux:sidebar.group heading="Chuyển sổ" class="mt-6 grid"><flux:sidebar.item icon="lock-closed" :href="route('crm.cutovers.index')" :current="request()->routeIs('crm.cutovers.*')" wire:navigate>Chuyển sổ tài chính</flux:sidebar.item></flux:sidebar.group>
@endif
