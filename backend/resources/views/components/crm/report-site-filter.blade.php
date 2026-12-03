@props(['sites', 'selectedSites', 'showQuick' => true, 'showMultiple' => true])

@php($selection = count($selectedSites) === $sites->count() ? '' : (count($selectedSites) === 1 ? $selectedSites[0] : 'custom'))

<div class="space-y-2">
    @if ($showQuick)
    <label class="block max-w-sm space-y-1 text-sm font-medium">
        <span>Sạp</span>
        <select class="block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"
            dusk="report-site-scope" wire:key="report-site-scope-{{ $selection }}" wire:change="selectReportSite($event.target.value)">
            <option value="" @selected($selection === '')>Tất cả sạp</option>
            @foreach ($sites as $site)
                <option value="{{ $site->id }}" @selected($selection === $site->id)>{{ $site->code }} · {{ $site->name }}{{ $site->is_active ? '' : ' (lịch sử)' }}</option>
            @endforeach
            @if ($selection === 'custom')
                <option value="custom" disabled selected>{{ count($selectedSites) }} sạp đã chọn</option>
            @endif
        </select>
    </label>
    @endif
    @if ($showMultiple && $sites->count() > 1)
        <details class="text-sm">
            <summary class="cursor-pointer font-medium">Chọn nhiều sạp</summary>
            <div class="mt-2 flex flex-wrap gap-x-6 gap-y-3">
                @foreach ($sites as $site)
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="siteIds" value="{{ $site->id }}" dusk="financial-report-site-{{ $site->id }}" />{{ $site->code }} · {{ $site->name }}{{ $site->is_active ? '' : ' (lịch sử)' }}</label>
                @endforeach
            </div>
        </details>
    @endif
</div>
