<article class="crm-section crm-document-reference space-y-4" dusk="financial-report-row">
    <header class="space-y-1"><h3 class="font-semibold">{{ $row['row_type'] === 'HANDOVER_ROOT' ? 'Bàn giao · '.\App\Livewire\Reports\Payments\ReportDisplay::label($row['destination_type']) : $row['label'] }}{{ isset($row['customer_name']) ? ' · '.$row['customer_code'].' · '.$row['customer_name'] : '' }}</h3><p class="text-sm text-zinc-500">{{ $row['site_name'] }}{{ isset($row['period_label']) ? ' · '.$row['period_label'] : '' }}</p>
        @if(isset($row['occurred_at']))
            <p class="text-xs text-zinc-500">{{ \App\Livewire\Reports\Payments\ReportDisplay::time($row['occurred_at']) }}</p>
        @endif
        @if(isset($row['basis']))
            <p class="text-sm">{{ \App\Livewire\Reports\Payments\ReportDisplay::label($row['basis']) }}</p>
        @endif
        @if(isset($row['source_version']))
            <p class="text-xs text-zinc-500">Phiên nguồn {{ $row['source_version'] }}</p>
        @endif
        @if(isset($row['row_scope']))
            <p class="text-xs text-zinc-500">{{ \App\Livewire\Reports\Payments\ReportDisplay::label($row['row_scope']) }}</p>
        @endif
        @if(($row['available'] ?? true) === false)
            <p class="text-sm text-amber-700 dark:text-amber-300">{{ \App\Livewire\Reports\Payments\ReportDisplay::label($row['unavailable_reason'] ?? $row['status'] ?? 'ORIGINAL_COUNT_UNAVAILABLE') }}</p>
        @endif
    </header>
    @if($row['row_type'] === 'SESSION' && ($row['basis'] ?? '') !== 'OPEN')
        <p class="text-sm text-zinc-500">Khả dụng để chi chỉ áp dụng khi quỹ đang mở. Biên bản đã chốt hoặc đang kiểm đếm không được dùng như quỹ có thể chi.</p>
    @endif
    <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach(\App\Livewire\Reports\Payments\ReportDisplay::metrics($row) as $metric)
            <div><dt class="text-xs text-zinc-500">{{ $metric['label'] }}</dt><dd class="mt-1 font-mono text-sm crm-document-reference" dusk="financial-row-{{ $metric['key'] }}">{{ $metric['value'] }}</dd></div>
        @endforeach
    </dl>
    <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
        @foreach(['seller'=>'Người bán','collector'=>'Người thu','actor'=>'Người xử lý','responsible_user'=>'Người chịu trách nhiệm','giver'=>'Người giao','recipient'=>'Người nhận','receiver'=>'Người thực nhận'] as $party => $label)
            @if(isset($row[$party.'_name']))
                <p>{{ $label }}: {{ $row[$party.'_name'] }}</p>
            @endif
        @endforeach
    </div>
    @include('livewire.reports.payments.nested', ['row' => $row])
    <div class="flex flex-wrap gap-4 text-sm">
        @foreach($row['source_refs'] as $source)
            @if(($source['can_view'] ?? false) && ($source['route'] ?? null))
                <a href="{{ $source['route'] }}" class="underline underline-offset-4" wire:navigate dusk="financial-source-link">{{ $source['label'] ?? 'Mở chứng từ nguồn' }}</a>
            @endif
        @endforeach
    </div>
</article>
