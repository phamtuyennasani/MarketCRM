<div class="min-w-0 w-full space-y-6" dusk="dashboard-report-loading">
    <header>
        <flux:heading size="xl" level="1">{{ __('Dashboard') }}</flux:heading>
        <p role="status" class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">Đang tải số liệu báo cáo…</p>
    </header>
    <div class="crm-kpis" aria-hidden="true">
        @for ($card = 0; $card < 4; $card++)
            <div class="crm-kpi space-y-3">
                <div class="h-3 w-24 rounded bg-zinc-200 dark:bg-zinc-800"></div>
                <div class="h-7 w-16 rounded bg-zinc-200 dark:bg-zinc-800"></div>
                <div class="h-3 w-32 rounded bg-zinc-200 dark:bg-zinc-800"></div>
            </div>
        @endfor
    </div>
</div>
