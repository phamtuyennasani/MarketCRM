<div class="min-w-0 w-full space-y-6" dusk="dashboard-report-loading">
    <x-crm.page-header :title="__('Dashboard')"><p role="status" class="crm-page-description">Đang tải số liệu báo cáo…</p></x-crm.page-header>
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
