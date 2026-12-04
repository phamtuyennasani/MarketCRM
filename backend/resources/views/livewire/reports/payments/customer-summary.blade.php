<section class="crm-section crm-document-reference space-y-4" dusk="customer-financial-reports">
    <header class="space-y-2"><h2 class="font-semibold">Tổng hợp tài chính theo khách</h2><p class="text-sm text-zinc-500">Từng điểm và tổng các điểm trong phạm vi được cấp dùng cùng một mốc dữ liệu.</p></header>
    @if($error)
        <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $error }}</p>
    @endif
    @if($report)
        <p class="text-sm">Mốc dữ liệu: {{ \App\Livewire\Reports\Payments\ReportDisplay::time($report['as_of']) }}</p>
        @if(!$report['summary']['complete'])
            <p class="text-sm text-amber-700 dark:text-amber-300">Có điểm chưa đối chiếu nợ đầu. Tổng bên dưới chỉ gồm số đã xác định; không coi điểm thiếu là 0.</p>
        @endif
        <dl class="grid gap-4 sm:grid-cols-3">
            <div><dt class="text-sm text-zinc-500">Nợ đầu khoảng</dt><dd class="font-mono crm-document-reference" dusk="customer-financial-opening">{{ \App\Livewire\Reports\Payments\ReportDisplay::value($report['summary']['opening_amount'], 'VND') }}</dd></div>
            <div><dt class="text-sm text-zinc-500">Phát sinh có dấu</dt><dd class="font-mono crm-document-reference" dusk="customer-financial-movement">{{ \App\Livewire\Reports\Payments\ReportDisplay::value($report['summary']['movement_amount'], 'VND') }}</dd></div>
            <div><dt class="text-sm text-zinc-500">{{ $report['summary']['complete'] ? 'Tổng nợ trong quyền' : 'Tổng nợ đã xác định' }}</dt><dd class="font-mono crm-document-reference" dusk="customer-financial-total">{{ \App\Livewire\Reports\Payments\ReportDisplay::value($report['summary']['closing_amount'], 'VND') }}</dd></div>
        </dl>
        <div class="divide-y divide-zinc-200 dark:divide-zinc-800" dusk="customer-financial-sites">
            @foreach($report['rows'] as $row)
                <div class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"><div><p class="font-medium">{{ $row['site_name'] }}</p><p class="text-xs text-zinc-500">{{ \App\Livewire\Reports\Payments\ReportDisplay::label($row['status']) }}</p></div><div class="flex flex-wrap items-center gap-4"><span class="font-mono crm-document-reference">{{ \App\Livewire\Reports\Payments\ReportDisplay::value($row['closing_amount'], 'VND') }}</span>
                    @foreach($row['source_refs'] as $source)
                        @if($source['can_view'] && $source['route'])
                            <a class="underline" href="{{ $source['route'] }}" wire:navigate>{{ $source['label'] }}</a>
                        @endif
                    @endforeach
                </div></div>
            @endforeach
        </div>
    @endif
    <div class="flex flex-wrap gap-4 text-sm">
        @foreach($links as $link)
            <a class="underline underline-offset-4" href="{{ route('crm.reports.payments.show', ['kind'=>$link['slug'], 'customer_id'=>$customerId, 'site_ids'=>$link['site_ids'], ...($asOf === '' ? [] : ['as_of'=>$asOf])]) }}" wire:navigate>{{ $link['label'] }}</a>
        @endforeach
    </div>
    <p class="text-xs text-zinc-500">Mở thu tiền và nghĩa vụ hoàn để xem từng nguồn, phân bổ, quyết định sửa hoặc xử lý tiền hàng trả/đảo và các lần chi thực tế của khách này.</p>
</section>
