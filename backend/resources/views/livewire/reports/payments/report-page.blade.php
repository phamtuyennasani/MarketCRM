<div class="min-w-0 w-full space-y-6" dusk="financial-report-page" x-data="{ unresolved: false }" x-on:financial-export-resolved.window="unresolved = false" x-bind:data-crm-dirty="unresolved || $wire.exportUnknown">
    <header class="crm-page-header"><div class="w-full min-w-0 space-y-4">
        <p class="text-sm text-zinc-500">Báo cáo tài chính</p>
        <h1 class="text-2xl font-semibold">{{ $title }}</h1>
        <nav aria-label="Nhóm báo cáo tài chính" class="crm-report-tabs">
            @foreach($kinds as $key => $label)
                <a class="{{ $key === $kind ? 'is-current' : '' }}" aria-current="{{ $key === $kind ? 'page' : 'false' }}" href="{{ route('crm.reports.payments.show', array_search($key, \App\Modules\Reporting\Financial\Data\FinancialReportKinds::SLUGS, true)) }}" wire:navigate>{{ $label }}</a>
            @endforeach
        </nav>
    </div></header>
    <form wire:submit="applyFilters" class="crm-section space-y-4" dusk="financial-report-filters">
        <x-crm.report-site-filter :sites="$sites" :selected-sites="$siteIds" />
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <label class="space-y-1 text-sm">Phiên báo cáo<select wire:model="mode" dusk="financial-report-mode" class="block w-full rounded-md border bg-transparent px-3 py-2"><option value="EFFECTIVE">Sau đối soát</option><option value="ORIGINAL">Biên bản đã chốt</option></select></label>
            <label class="space-y-1 text-sm">Khoảng phát sinh<select wire:model.live="rangeMode" dusk="financial-report-range" class="block w-full rounded-md border bg-transparent px-3 py-2"><option value="ALL">Tất cả tới mốc dữ liệu</option><option value="ONE">Một kỳ kinh doanh</option><option value="RANGE">Khoảng kỳ kinh doanh</option><option value="DATES">Khoảng ngày giờ</option></select></label>
            <flux:input type="datetime-local" step="any" wire:model="asOf" label="Mốc dữ liệu (giờ Việt Nam)" dusk="financial-report-as-of" />
            @if($rangeMode === 'ONE')
                <label class="space-y-1 text-sm">Kỳ kinh doanh<select wire:model="periodId" dusk="financial-report-period" class="block w-full rounded-md border bg-transparent px-3 py-2"><option value="">Chọn kỳ</option>@foreach($periods as $period)<option value="{{ $period->id }}">{{ $period->label }}</option>@endforeach</select></label>
            @elseif($rangeMode === 'RANGE')
                <label class="space-y-1 text-sm">Từ kỳ<select wire:model="fromPeriodId" dusk="financial-report-from-period" class="block w-full rounded-md border bg-transparent px-3 py-2"><option value="">Chọn kỳ bắt đầu</option>@foreach($periods as $period)<option value="{{ $period->id }}">{{ $period->label }}</option>@endforeach</select></label>
                <label class="space-y-1 text-sm">Đến kỳ<select wire:model="toPeriodId" dusk="financial-report-to-period" class="block w-full rounded-md border bg-transparent px-3 py-2"><option value="">Chọn kỳ kết thúc</option>@foreach($periods as $period)<option value="{{ $period->id }}">{{ $period->label }}</option>@endforeach</select></label>
            @elseif($rangeMode === 'DATES')
                <flux:input type="datetime-local" step="any" wire:model="fromAt" label="Từ ngày giờ (bao gồm)" dusk="financial-report-from-at" />
                <flux:input type="datetime-local" step="any" wire:model="toAt" label="Đến ngày giờ (không bao gồm)" dusk="financial-report-to-at" />
            @endif
            @if($customerFilter)
                <label class="space-y-1 text-sm">Khách hàng<select wire:model="customerId" dusk="financial-report-customer" class="block w-full rounded-md border bg-transparent px-3 py-2"><option value="">Tất cả khách</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->code }} · {{ $customer->name }}</option>@endforeach</select></label>
            @endif
            @if($sellerFilter)
                <label class="space-y-1 text-sm">Người bán<select wire:model="sellerId" dusk="financial-report-seller" class="block w-full rounded-md border bg-transparent px-3 py-2"><option value="">Tất cả người bán</option>@foreach($sellers as $seller)<option value="{{ $seller->id }}">{{ $seller->name }}</option>@endforeach</select></label>
            @endif
            @if($collectorFilter)
                <label class="space-y-1 text-sm">Người thu tiền<select wire:model="collectorId" dusk="financial-report-collector" class="block w-full rounded-md border bg-transparent px-3 py-2"><option value="">Tất cả người thu</option>@foreach($collectors as $collector)<option value="{{ $collector->id }}">{{ $collector->name }}</option>@endforeach</select></label>
            @endif
        </div>
        <p class="text-sm text-zinc-500">Một kỳ, khoảng kỳ và khoảng ngày giờ được chọn riêng. Danh sách lựa chọn hiển thị tối đa 500 mục mỗi nhóm; tổng báo cáo vẫn tính toàn bộ nguồn trong bộ lọc.</p>
        @if($kind === 'pay_collections' && $sellerId !== '')
            <p class="text-sm">Đang lọc thu gắn với đơn của người bán; phiếu thu nợ độc lập không có người bán. Nếu chọn cả người thu, kết quả phải khớp cả hai.</p>
        @endif
        <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" type="submit" variant="primary" dusk="financial-report-apply">Xem báo cáo</flux:button><flux:button class="crm-wrap-button" type="button" wire:click="refreshNow" dusk="financial-report-refresh">Làm mới tới hiện tại</flux:button></div>
    </form>
    @if($errors->any())
        <div role="alert" class="crm-notice space-y-1" data-tone="danger" dusk="financial-report-errors">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif
    @if($notice !== '')
        <p role="status" class="crm-notice" dusk="financial-report-notice">{{ $notice }}</p>
    @endif
    @if($report)
        <section class="space-y-4" dusk="financial-report-result">
            <div class="crm-section flex flex-wrap items-start justify-between gap-6 text-sm">
                <div class="min-w-0 space-y-2 crm-document-reference"><h2 class="font-semibold">{{ \App\Livewire\Reports\Payments\ReportDisplay::label($report['mode']) }}</h2><p>Mốc dữ liệu: <strong dusk="financial-report-captured-at">{{ \App\Livewire\Reports\Payments\ReportDisplay::time($report['as_of']) }}</strong></p><p>Đọc dữ liệu lúc: {{ \App\Livewire\Reports\Payments\ReportDisplay::time($report['data_as_of']) }}</p><p>Phạm vi: {{ $sites->whereIn('id', $report['scope']['site_ids'])->pluck('name')->implode(' · ') }}</p></div>
                <div class="min-w-0 space-y-3 crm-report-export">
                    @if($exportInput !== [])
                        <p class="max-w-md">CSV đã chuẩn bị từ mốc {{ \App\Livewire\Reports\Payments\ReportDisplay::time($exportInput['as_of']) }}. Bộ lọc và mã yêu cầu được giữ nguyên cho tới khi biết kết quả.</p>
                        @if($exportInput['expected_source_fingerprint'] !== $report['source_fingerprint'])
                            <p class="max-w-md text-amber-700 dark:text-amber-300">Nguồn đang hiển thị đã khác bản đã chuẩn bị. Yêu cầu xuất sẽ kiểm tra lại phiên nguồn; bản mới cần được xem và xác nhận lại.</p>
                        @endif
                        <flux:button class="crm-wrap-button" wire:click="exportCsv" x-on:click="unresolved = true" wire:loading.attr="disabled" dusk="financial-report-export">Xác nhận lưu / thử lại đúng yêu cầu</flux:button>
                        <flux:button class="crm-wrap-button" wire:click="lookupExport" wire:loading.attr="disabled" dusk="financial-report-export-lookup">Tra kết quả cùng mã</flux:button>
                    @else
                        <flux:button class="crm-wrap-button" wire:click="prepareExport" wire:loading.attr="disabled" dusk="financial-report-export-prepare">Chuẩn bị CSV từ màn đã xem</flux:button>
                    @endif
                    @if($exportId)
                        <a href="{{ route('crm.reports.payments.exports.download', $exportId) }}" class="block font-medium underline" dusk="financial-report-download">Tải CSV đã lưu</a>
                    @endif
                </div>
            </div>
            <p class="text-sm text-zinc-500">“Biên bản đã chốt” giữ phiên nguồn lúc chốt; “Sau đối soát” phản ánh các quyết định đã duyệt tới mốc dữ liệu. Sổ nợ, chi thật và trách nhiệm bàn giao vẫn theo lần ghi thực tế; đổi phiên báo cáo không viết lại sổ hoặc biên bản.</p>
            @if($kind === 'pay_cash')
                <p class="text-sm text-zinc-500" dusk="financial-cash-date-scope">Khi lọc khoảng ngày giờ, chỉ hiện ca có mở quỹ, phát sinh tiền, sửa tiền đã áp dụng hoặc hoạt động kiểm quỹ trong khoảng từ thời điểm bắt đầu (bao gồm) tới thời điểm kết thúc (không bao gồm). Số dư và số kiểm quỹ vẫn tại cùng mốc dữ liệu; tổng thu/chi chỉ tính phát sinh trong khoảng, không cộng số dư cuối các ca.</p>
            @endif
            @if(($report['summary']['unavailable_count'] ?? 0) > 0 || ($report['summary']['complete'] ?? true) === false)
                <p class="crm-notice" data-tone="warning" dusk="financial-report-incomplete">Có nguồn chưa có biên bản gốc hoặc tài khoản chưa đối chiếu tại mốc này. Số đã xác định là tổng một phần; mục thiếu hiện “Chưa xác định”, không được coi là 0.</p>
            @endif
            <dl class="crm-section crm-data-summary grid gap-6 sm:grid-cols-2 xl:grid-cols-4" dusk="financial-report-summary">
                @foreach(\App\Livewire\Reports\Payments\ReportDisplay::metrics($report['summary']) as $metric)
                    <div class="min-w-0"><dt class="text-sm text-zinc-500">{{ $metric['label'] }}</dt><dd class="mt-2 font-mono text-lg crm-document-reference" dusk="financial-summary-{{ $metric['key'] }}">{{ $metric['value'] }}</dd></div>
                @endforeach
            </dl>
        </section>
        <section class="space-y-4" dusk="financial-report-rows"><h2 class="text-lg font-semibold">Chi tiết và chứng từ nguồn</h2>
            @forelse($report['rows'] as $row)
                @include('livewire.reports.payments.row', ['row' => $row])
            @empty
                <p class="crm-section p-6 text-sm text-zinc-500">Chưa có phát sinh trong bộ lọc và phạm vi được xem.</p>
            @endforelse
            <div class="flex flex-wrap items-center gap-3 text-sm"><span>Trang {{ $report['pagination']['page'] }} / {{ $report['pagination']['last_page'] }} · {{ $report['pagination']['total'] }} dòng</span>
                @if($report['pagination']['page'] > 1)
                    <flux:button class="crm-wrap-button" wire:click="previousPage" dusk="financial-report-previous">Trang trước</flux:button>
                @endif
                @if($report['pagination']['page'] < $report['pagination']['last_page'])
                    <flux:button class="crm-wrap-button" wire:click="nextPage" dusk="financial-report-next">Trang tiếp</flux:button>
                @endif
            </div>
        </section>
    @endif
</div>
