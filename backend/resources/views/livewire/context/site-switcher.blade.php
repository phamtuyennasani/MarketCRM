<div class="crm-site-context" dusk="site-switcher">
    <label for="crm-site-id" class="crm-context-label">Sạp thao tác</label>
    @if($sites->isEmpty())
        <span class="font-medium">Chưa chọn</span>
    @else
        <div class="crm-site-selection">
            <select id="crm-site-id" wire:model="siteId" dusk="site-select" class="border px-3 py-2">
                <option value="">Chọn sạp khi thao tác</option>
                @foreach($sites as $site)
                    <option value="{{ $site->id }}">{{ $site->code }} · {{ $site->name }}</option>
                @endforeach
            </select>
            <button type="button" wire:click="selectSite" wire:confirm="Đổi sạp thao tác sẽ tải lại trang. Hãy lưu nội dung đang nhập trước khi tiếp tục." wire:loading.attr="disabled" dusk="site-confirm" class="crm-site-confirm">Đổi sạp</button>
        </div>
    @endif
</div>
