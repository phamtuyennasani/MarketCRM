<x-layouts::app :title="__('Dashboard')">
    <div class="min-w-0 w-full" dusk="dashboard-shell">
        @php
            $access = app(\App\Modules\Identity\Access::class);
            $hasReports = $access->sites(auth()->user(), false)->contains(fn ($site) => $access->allows(auth()->user(), 'reports.view', $site->id) && $access->allows(auth()->user(), 'sales.view', $site->id));
            $hasStockReports = $access->sites(auth()->user(), false)->contains(fn ($site) => $access->allows(auth()->user(), 'reports.view', $site->id) && $access->allows(auth()->user(), 'stock.view', $site->id));
        @endphp
        @if($hasReports)
            <livewire:reports.report-page kind="dashboard" />
        @elseif($hasStockReports)
            <livewire:reports.report-page kind="stock" />
        @else
        <div class="mb-8 border-b border-zinc-200 pb-6 dark:border-zinc-800">
            <flux:heading size="xl" level="1">{{ __('Dashboard') }}</flux:heading>
            <flux:subheading class="mt-2">Theo dõi hoạt động bán hàng, tồn kho và kỳ ca tại điểm làm việc.</flux:subheading>
        </div>
        <section aria-labelledby="workspace-empty-heading" class="flex min-h-96 flex-col items-center justify-center rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700 sm:px-12">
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
