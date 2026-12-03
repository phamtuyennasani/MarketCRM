<div class="flex flex-wrap items-center gap-2" dusk="site-switcher">
    <label for="crm-site-id" class="text-zinc-500 dark:text-zinc-400">Sạp thao tác</label>
    @if($sites->isEmpty())
        <span class="font-medium">Chưa chọn</span>
    @else
        <select id="crm-site-id" wire:model="siteId" dusk="site-select" class="max-w-52 rounded-md border border-zinc-300 bg-white px-2 py-1 text-sm dark:border-zinc-700 dark:bg-zinc-900">
            <option value="">Chọn sạp khi thao tác</option>
            @foreach($sites as $site)
                <option value="{{ $site->id }}">{{ $site->code }} · {{ $site->name }}</option>
            @endforeach
        </select>
        <button type="button" wire:click="selectSite" wire:confirm="Đổi sạp thao tác sẽ tải lại trang. Hãy lưu nội dung đang nhập trước khi tiếp tục." wire:loading.attr="disabled" dusk="site-confirm" class="rounded-md border border-zinc-300 px-2 py-1 text-xs font-medium disabled:opacity-50 dark:border-zinc-700">Đổi sạp</button>
    @endif
</div>
