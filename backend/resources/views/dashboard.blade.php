<x-layouts::app :title="__('Dashboard')">
    <div class="min-w-0 w-full" dusk="dashboard-shell">
        @php
            $access = app(\App\Modules\Identity\Access::class)->siteAccess(auth()->user(), activeOnly: false);
            $hasReports = $access->sitesWith(['reports.view', 'sales.view'])->isNotEmpty();
            $hasStockReports = $access->sitesWith(['reports.view', 'stock.view'])->isNotEmpty();
        @endphp
        @if($hasReports)
            <livewire:reports.report-page kind="dashboard" defer />
        @elseif($hasStockReports)
            <livewire:reports.report-page kind="stock" defer />
        @else
        <x-crm.page-header :title="__('Dashboard')" description="Theo dõi hoạt động bán hàng, tồn kho và kỳ ca tại điểm làm việc." class="mb-8" />
        <section aria-labelledby="workspace-empty-heading" class="crm-section crm-empty min-h-96">
            <div class="mb-5 flex size-14 items-center justify-center rounded-full bg-zinc-100 dark:bg-zinc-800" aria-hidden="true">
                <flux:icon.building-storefront class="size-6 text-zinc-500 dark:text-zinc-400" />
            </div>
            <flux:heading id="workspace-empty-heading" size="lg" level="2">Chưa có dữ liệu hoạt động</flux:heading>
            <flux:text class="mt-3 max-w-md">Chưa có điểm bán và kỳ ca được chọn. Dữ liệu bán hàng, tồn kho và chứng từ sẽ xuất hiện khi điểm bán bắt đầu vận hành.</flux:text>
            <flux:button :href="route('profile.edit')" variant="outline" class="mt-6" wire:navigate>Thông tin tài khoản</flux:button>
        </section>
        @endif
    </div>
</x-layouts::app>
