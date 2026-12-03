<div class="min-w-0 w-full space-y-6" dusk="report-page">
    @if($kind === 'dashboard')
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div><h1 class="text-3xl font-semibold tracking-tight">Tổng quan kinh doanh</h1><p class="mt-2 text-sm text-zinc-500">Nắm nhanh doanh thu, lượng hàng và tình hình tồn kho.</p></div>
            @if($report)<p class="pt-1 text-sm text-zinc-500">Dữ liệu đến <time class="font-medium text-zinc-700 dark:text-zinc-300">{{ \Carbon\CarbonImmutable::parse($report['as_of'])->setTimezone(config('crm.business_timezone'))->format('H:i · d/m/Y') }}</time></p>@endif
        </header>
        @php($extraFilterCount = count(array_filter([$productId, $lotId, $condition, $supplierId, $customerId, $sellerId, $fromAt, $asOf, $costAsOf, !$includeCosts])))
        <details class="crm-dashboard-filters">
            <summary><span class="flex items-center gap-2 font-medium"><flux:icon.adjustments-horizontal class="size-4" />Bộ lọc báo cáo</span><span class="text-zinc-500">{{ count($siteIds) }} điểm bán · {{ $periodId ? ($periods->firstWhere('id', $periodId)?->label ?? 'Kỳ đã chọn') : (($fromPeriodId || $toPeriodId) ? 'Khoảng kỳ đã chọn' : 'Tất cả kỳ') }}
                @if($extraFilterCount)
                    · {{ $extraFilterCount }} điều kiện bổ sung
                @endif
            </span><flux:icon.chevron-down class="crm-disclosure-icon size-4" /></summary>
    @else
    <header class="border-b border-zinc-200 pb-6 dark:border-zinc-800"><p class="mb-2 text-sm text-zinc-500">Báo cáo trong phạm vi được cấp quyền</p><h1 class="text-2xl font-semibold">{{ $title }}</h1><p class="mt-2 text-sm text-zinc-500">Kỳ ca tính từ chiều tối đến sáng hôm sau. Mốc tồn kho và mốc chọn giá nhập được xem riêng.</p></header>
    <nav aria-label="Loại báo cáo" class="flex flex-wrap gap-2">
        @foreach($kinds as $key => $label)
            <a href="{{ route('crm.reports.show', $key) }}" wire:navigate @class(['rounded-md border px-3 py-2 text-sm', 'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900'=>$kind===$key, 'border-zinc-300 dark:border-zinc-700'=>$kind!==$key])>{{ $label }}</a>
        @endforeach
    </nav>
    @endif
    <form wire:submit="applyFilters" class="space-y-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-800">
        <fieldset><legend class="mb-2 text-sm font-medium">Điểm bán</legend><div class="flex flex-wrap gap-4">
            @foreach($sites as $site)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="siteIds" value="{{ $site->id }}" />{{ $site->code }} · {{ $site->name }}</label>
            @endforeach
        </div></fieldset>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @if(in_array($kind, ['dashboard','sales','costs'], true))
                <label class="text-sm">Kỳ ca<select wire:model="periodId" dusk="report-period" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Tất cả / khoảng kỳ</option>@foreach($periods as $period)<option value="{{ $period->id }}">{{ $period->label }}</option>@endforeach</select></label>
                <label class="text-sm">Từ kỳ<select wire:model="fromPeriodId" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Không giới hạn</option>@foreach($periods as $period)<option value="{{ $period->id }}">{{ $period->label }}</option>@endforeach</select></label>
                <label class="text-sm">Đến kỳ<select wire:model="toPeriodId" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Không giới hạn</option>@foreach($periods as $period)<option value="{{ $period->id }}">{{ $period->label }}</option>@endforeach</select></label>
            @endif
            <label class="text-sm">Sản phẩm<select wire:model="productId" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Tất cả sản phẩm</option>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></label>
            <label class="text-sm">Lô hàng trong phạm vi được xem<select wire:model="lotId" dusk="report-lot" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Tất cả lô</option>@foreach($lots as $lot)<option value="{{ $lot->id }}">{{ $lot->lot_code }} · {{ $lot->product->name }}</option>@endforeach</select></label>
            @if($showCondition)
                <label class="text-sm">Trạng thái tồn<select wire:model="condition" dusk="report-condition" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">SELLABLE và HOLD</option><option value="SELLABLE">Có thể bán (SELLABLE)</option><option value="HOLD">Tạm giữ (HOLD)</option></select></label>
            @endif
            @if($suppliers->isNotEmpty())
                <label class="text-sm">Nhà cung cấp<select wire:model="supplierId" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Tất cả nhà cung cấp</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }}</option>@endforeach</select></label>
            @endif
            @if(in_array($kind, ['dashboard','sales','costs'], true))
                <label class="text-sm">Người bán<select wire:model="sellerId" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Tất cả người bán</option>@foreach($sellers as $seller)<option value="{{ $seller->id }}">{{ $seller->name }}</option>@endforeach</select></label>
                @if($customers->isNotEmpty())
                    <label class="text-sm">Khách sỉ<select wire:model="customerId" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Tất cả khách</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }}</option>@endforeach</select></label>
                @endif
            @endif
            @if($kind!=='sales')
                <flux:input type="datetime-local" wire:model="fromAt" label="Từ mốc nhập xuất (giờ Việt Nam, trống = lũy kế)" />
            @endif
            <flux:input type="datetime-local" wire:model="asOf" label="Dữ liệu đến (giờ Việt Nam, trống = hiện tại)" dusk="report-as-of" />
            <flux:input type="datetime-local" wire:model="costAsOf" label="Chọn giá tại (giờ Việt Nam, trống = hiện tại)" dusk="report-cost-as-of" />
        </div>
        <p class="text-sm text-zinc-500">Sản phẩm, lô và nhà cung cấp áp dụng cho cả bán hàng và kho. Trạng thái tồn chỉ lọc phần kho; bộ lọc người bán và khách chỉ lọc phần bán hàng, không thay đổi tồn.</p>
        <div class="flex flex-wrap items-center justify-between gap-4"><label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="includeCosts" />Hiện giá vốn nếu đủ quyền</label><flux:button type="submit" variant="primary" wire:loading.attr="disabled" dusk="report-apply">Xem báo cáo</flux:button></div>
    </form>
    @if($kind === 'dashboard')</details>@endif
    @if($errors->any())
        <div role="alert" class="rounded-md border border-red-300 p-4 text-sm text-red-800 dark:text-red-300">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
    @endif
    @if($report)
        @if($kind === 'dashboard')
            <section dusk="report-result">@include('livewire.reports.dashboard-overview')</section>
            <details class="crm-dashboard-details">
                <summary><span><strong>Số liệu chi tiết và xuất CSV</strong><span class="mt-1 block text-sm text-zinc-500">Xem từng chỉ tiêu, chứng từ nguồn và trạng thái kỳ ca.</span></span><flux:icon.chevron-down class="crm-disclosure-icon size-4" /></summary>
                <nav aria-label="Loại báo cáo" class="mb-6 flex flex-wrap gap-2">
                    @foreach($kinds as $key => $label)
                        <a href="{{ route('crm.reports.show', $key) }}" wire:navigate class="rounded-md border border-zinc-200 px-3 py-2 text-sm hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800">{{ $label }}</a>
                    @endforeach
                </nav>
        @endif
        <section class="space-y-4" @if($kind !== 'dashboard') dusk="report-result" @endif>
            <div class="flex flex-wrap justify-between gap-4 border-b border-zinc-200 pb-4 text-sm dark:border-zinc-800">
                <div class="space-y-1"><p>Dữ liệu đến: <strong>{{ \Carbon\CarbonImmutable::parse($report['as_of'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s.u') }}</strong></p><p>Chọn giá tại: {{ \Carbon\CarbonImmutable::parse($report['cost_as_of'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s.u') }}</p><p class="text-zinc-500">Đọc dữ liệu lúc: {{ \Carbon\CarbonImmutable::parse($report['data_as_of'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s') }}</p></div>
                <div class="space-y-2">
                    @if($exportInput)
                        <p class="max-w-sm text-sm">CSV đã chuẩn bị: dữ liệu đến {{ $exportInput['as_of'] }}, chọn giá tại {{ $exportInput['cost_as_of'] }}. Bộ lọc đã được giữ riêng cho yêu cầu này.</p>
                        <flux:button wire:click="exportCsv" wire:loading.attr="disabled" dusk="report-export">Xác nhận lưu CSV / thử lại</flux:button>
                    @else
                        <flux:button wire:click="prepareExport" wire:loading.attr="disabled" dusk="report-export-prepare">Chuẩn bị bản CSV</flux:button>
                    @endif
                    @if($exportId)
                        <a href="{{ route('crm.reports.exports.download', $exportId) }}" dusk="report-download" class="block font-medium underline">Tải CSV đã lưu</a>
                    @endif
                </div>
            </div>
            @if($notice)
                <p role="status" class="text-sm">{{ $notice }}</p>
            @endif
            @if(!($report['cost_scope']['included'] ?? false))
                <p class="border-l-4 border-zinc-400 bg-zinc-50 p-4 text-sm dark:bg-zinc-900">Báo cáo đang hiển thị số lượng và doanh thu. Cần quyền xem giá tại toàn bộ các điểm đã chọn để xem giá vốn và lãi.</p>
            @elseif(!($report['summary']['costs']['complete'] ?? true))
                <p class="border-l-4 border-amber-500 bg-amber-50 p-4 text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-100" dusk="report-missing-cost">Chưa đủ giá nhập tại mốc đã chọn. Chỉ tiêu nào thiếu giá sẽ hiện “Chưa xác định”; số đã biết chỉ phản ánh các lô có giá. Giá vốn bán, giá trị tồn và hao hụt được kiểm tra đủ giá riêng.</p>
            @endif
            @if(in_array($kind, ['dashboard','costs'], true))
                <p class="text-sm text-zinc-500">Bán hàng và giá vốn bán theo kỳ ca đã chọn. Tồn lấy tại mốc dữ liệu; nhập xuất và hao hụt tính từ mốc đầu tới mốc dữ liệu, hoặc lũy kế khi để trống mốc đầu.</p>
            @endif
            @foreach(['sales'=>'Bán hàng', 'stock'=>'Tồn kho tại cùng một mốc', 'flows'=>'Nhập xuất từ mốc đầu tới mốc dữ liệu', 'transfers'=>'Điều chuyển', 'costs'=>'Giá vốn và lãi gộp'] as $group => $heading)
                @php($values = $group === 'sales' ? $report['summary'] : ($report['summary'][$group] ?? []))
                @php($metrics = \App\Modules\Reporting\Resources\ReportLabels::metrics($values, $group === 'transfers' ? 'transfers' : null))
                @if($metrics)
                    <div><h2 class="mb-3 font-semibold">{{ $heading }}</h2><dl class="grid gap-px overflow-hidden rounded-md border border-zinc-200 bg-zinc-200 sm:grid-cols-2 lg:grid-cols-4 dark:border-zinc-700 dark:bg-zinc-700">@foreach($metrics as $label => $value)<div class="bg-white p-4 dark:bg-zinc-900"><dt class="text-xs text-zinc-500">{{ $label }}</dt><dd class="mt-2 font-mono text-lg" @if($label==='Số đơn') dusk="report-orders" @endif>{{ $value ?? 'Chưa xác định' }}</dd></div>@endforeach</dl></div>
                @endif
            @endforeach
            <details class="rounded-md border border-zinc-200 p-4 text-sm dark:border-zinc-800">
                <summary class="cursor-pointer font-medium">Trạng thái kỳ và điểm trong phạm vi báo cáo</summary>
                <div class="mt-3 space-y-2">
                    @foreach($report['periods'] as $period)
                        <p>{{ $period['label'] }} · {{ ['DRAFT'=>'Dự kiến','ACTIVE'=>'Đang hoạt động','CLOSED'=>'Đã chốt','CANCELLED'=>'Đã hủy'][$period['status']] ?? $period['status'] }}</p>
                    @endforeach
                    @foreach($report['sites'] as $site)
                        <p>{{ $site['code'] }} · {{ $site['name'] }} · {{ ['NOT_OPERATING'=>'Chưa vận hành','NOT_OPEN'=>'Chưa mở','SKIPPED'=>'Nghỉ kỳ','OPEN'=>'Đang mở','COUNTING'=>'Đang kiểm kê','CLOSED'=>'Đã chốt'][$site['state']] ?? 'Chưa có ca' }}</p>
                    @endforeach
                    <p class="font-medium">Tỷ lệ chốt: {{ $report['summary']['closure']['ratio_label'] }} · {{ ['NO_OPERATING_SITES'=>'Kỳ không có điểm vận hành','COMPLETE'=>'Các điểm đã chốt','INCOMPLETE'=>'Còn điểm chưa chốt'][$report['summary']['closure']['status']] }}</p>
                </div>
            </details>
        </section>
        <section class="space-y-3"><h2 class="font-semibold">Chi tiết và chứng từ nguồn</h2>
            @forelse($rows as $row)
                <article class="rounded-md border border-zinc-200 p-4 dark:border-zinc-800">
                    <h3 class="font-medium">{{ $row['product']['name'] ?? '' }} {{ isset($row['lot']) ? '· '.$row['lot']['lot_code'] : '' }}</h3><p class="mt-1 text-sm text-zinc-500">{{ $row['site_name'] ?? '' }} {{ isset($row['period']) ? '· '.$row['period']['label'] : '' }} {{ ($row['location_type'] ?? '')==='TRANSIT' ? '· Đang vận chuyển' : '' }} {{ ($row['condition'] ?? '')==='HOLD' ? '· Tạm giữ' : '' }}</p>
                    <dl class="mt-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-5">@foreach(\App\Modules\Reporting\Resources\ReportLabels::metrics([...$row, ...($row['costs'] ?? [])], $kind) as $label => $value)<div><dt class="text-xs text-zinc-500">{{ $label }}</dt><dd class="mt-1 font-mono text-sm">{{ $value ?? 'Chưa xác định' }}</dd></div>@endforeach</dl>
                    <div class="mt-4 flex flex-wrap gap-3 text-sm">@foreach($row['source_refs'] ?? [] as $source)
                        @if(($source['can_view'] ?? false) && ($source['route'] ?? null))
                            <a class="underline underline-offset-4" href="{{ $source['route'] }}" wire:navigate>Xem chứng từ {{ $loop->iteration }}</a>
                        @endif
                    @endforeach</div>
                </article>
            @empty
                <p class="rounded-md border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500">Chưa có phát sinh trong bộ lọc và phạm vi được xem.</p>
            @endforelse
            {{ $rows->links() }}
        </section>
        @if($kind === 'dashboard')</details>@endif
    @endif
</div>
