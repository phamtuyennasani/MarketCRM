<div class="min-w-0 w-full space-y-6" dusk="transfer-draft-form" data-crm-dirty="true" data-command-source="{{ $this->getId() }}"
    x-data="{ unresolved: false }" x-on:crm-command-resolved.window="if ($event.detail.source === $el.dataset.commandSource) unresolved = false">
    <a href="{{ $transferId ? route('crm.transfers.show',$transferId) : route('crm.transfers.index') }}" wire:navigate wire:confirm="Rời nội dung đang nhập? Nếu chưa rõ kết quả, hãy tra trước." class="crm-document-reference text-sm underline underline-offset-4">← Điều chuyển</a>
    <header class="crm-page-header"><div class="min-w-0 space-y-2">@if($siteId !== '')<p class="mb-2 text-sm text-zinc-500">Điểm gửi {{ $options['source_site']['name'] }}</p>@endif<h1 class="text-2xl font-semibold">{{ $transferId ? 'Sửa phiếu chưa xuất' : 'Lập phiếu điều chuyển' }}</h1><p class="mt-2 text-sm text-zinc-500">Nháp chưa giữ hoặc trừ tồn. Người gửi cần xác nhận đúng lô thực chuyển khi xuất.</p></div></header>
    @if($siteId === '')
        <x-crm.command-site-picker :sites="$creationSites" />
    @else
    @include('livewire.shifts.messages')
    <div x-show="unresolved || $wire.pending" x-cloak role="status" class="crm-notice space-y-3" data-tone="warning"><p class="text-sm">Chưa xác định được kết quả. Giữ nguyên nội dung và mã yêu cầu.</p><div class="flex flex-wrap gap-3"><flux:button wire:click="lookupResult" wire:loading.attr="disabled" dusk="transfer-draft-lookup">Tra kết quả</flux:button><flux:button wire:click="retry" wire:loading.attr="disabled" dusk="transfer-draft-retry">Thử lại cùng nội dung</flux:button></div></div>
    @if(!$canEdit)<p role="alert" class="crm-notice text-sm" data-tone="warning">Hiện chưa đủ quyền sửa hoặc xem kho nguồn. Vẫn có thể tra hoặc gửi lại yêu cầu đã xác nhận.</p>@endif
    <form wire:submit="save" class="space-y-5"><fieldset class="space-y-5" x-bind:disabled="unresolved || $wire.pending || {{ $canEdit ? 'false' : 'true' }}">
        <label class="block text-sm">Điểm nhận<select wire:model="form.destination_site_id" required dusk="transfer-destination" class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="">Chọn điểm nhận khác điểm gửi</option>@foreach($options['destinations'] as $destination)<option value="{{ $destination['id'] }}">{{ $destination['code'] }} · {{ $destination['name'] }}</option>@endforeach</select></label>
        <div class="flex flex-wrap items-center justify-between gap-3"><h2 class="font-semibold">Các lô dự kiến chuyển</h2><flux:button type="button" wire:click="addLine" dusk="transfer-add-line">Thêm lô</flux:button></div>
        @foreach($form['lines'] as $index=>$row)<div wire:key="transfer-draft-line-{{ $row['ui_key'] }}" class="crm-section grid items-end gap-4 sm:grid-cols-[minmax(0,1fr)_10rem_auto]">
            <label class="text-sm">Lô thực chuyển<select wire:model="form.lines.{{ $index }}.lot_id" required dusk="transfer-lot-{{ $index }}" class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="">Chọn lô SELLABLE tại nguồn</option>
                @if($row['lot_id'] && !collect($options['lots'])->contains('lot_id',$row['lot_id']))<option value="{{ $row['lot_id'] }}">Lô đã chọn không còn trong danh sách khả dụng, cần đọc lại trước khi xuất</option>@endif
                @foreach($options['lots'] as $lot)<option value="{{ $lot['lot_id'] }}">{{ $lot['product']['name'] }} · {{ $lot['lot_code'] }} · còn {{ $lot['available_qty'] }} kg</option>@endforeach
            </select></label>
            <flux:input wire:model="form.lines.{{ $index }}.qty" label="Kg net dự kiến" inputmode="decimal" required :dusk="'transfer-qty-'.$index"/>
            <button type="button" wire:click="removeLine({{ $index }})" class="pb-2 text-sm text-red-600 underline">Bỏ lô</button>
        </div>@endforeach
        @if(!$options['lots'])<p class="text-sm text-amber-700">Điểm gửi chưa có lô SELLABLE khả dụng. Đọc lại kho hoặc xử lý hàng đang HOLD trước khi xuất.</p>@endif
        <flux:textarea wire:model="form.notes" label="Ghi chú chuyến" rows="3" dusk="transfer-draft-notes"/>
        <div class="flex flex-wrap gap-3"><flux:button type="submit" variant="primary" wire:loading.attr="disabled" dusk="transfer-draft-review">Kiểm tra nội dung nháp</flux:button><flux:button type="button" wire:click="refreshVersion" wire:loading.attr="disabled">Đọc lại phiên bản</flux:button></div>
    </fieldset></form>
    @if($transferId)<section class="crm-section space-y-3"><h2 class="font-semibold">Hủy phiếu chưa xuất</h2><fieldset class="space-y-3" x-bind:disabled="unresolved || $wire.pending || {{ $canEdit ? 'false' : 'true' }}"><flux:textarea wire:model="cancellationReason" label="Lý do hủy nháp" rows="2"/><flux:button wire:click="cancel" wire:loading.attr="disabled" dusk="transfer-draft-cancel-review">Kiểm tra hủy nháp</flux:button></fieldset></section>@endif
    @if($confirmedInput)<section class="crm-section space-y-4" dusk="transfer-draft-review-panel"><h2 class="font-semibold">{{ $pendingOperation==='transfers.cancel' ? 'Xác nhận hủy nháp' : 'Xác nhận lưu nháp' }}</h2>
        @if($pendingOperation==='transfers.cancel')<p class="text-sm">{{ $confirmedInput['reason'] }}</p>@else<p class="text-sm">Điểm nhận: {{ collect($options['destinations'])->firstWhere('id',$confirmedInput['destination_site_id'])['name'] ?? 'Điểm đã chọn' }} · {{ count($confirmedInput['lines']) }} dòng lô.</p><p class="text-sm text-zinc-500">Lưu phiếu chưa làm thay đổi số dư. Tiếp theo mở phiếu và kiểm tra trước khi xuất.</p>@endif
        <flux:button variant="primary" wire:click="post" x-on:click="unresolved = true" x-show="!unresolved && !$wire.pending" wire:loading.attr="disabled" dusk="transfer-draft-confirm">{{ $pendingOperation==='transfers.cancel' ? 'Xác nhận hủy nháp' : 'Lưu nháp' }}</flux:button>
    </section>@endif
    @endif
</div>
