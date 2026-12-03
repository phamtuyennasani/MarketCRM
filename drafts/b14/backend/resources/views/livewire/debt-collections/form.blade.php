<x-crm.financial-command class="min-w-0 w-full space-y-6" dusk="debt-collection-form">
    <header class="border-b border-zinc-200 pb-6 dark:border-zinc-800">
        <h1 class="text-2xl font-semibold">Thu nợ · {{ $site->name }}</h1>
        <p class="mt-2 text-sm text-zinc-500">Thu vào nợ cộng dồn của khách tại điểm này. Tiền dư được trả lại khách.</p>
    </header>
    <flux:button :href="route('crm.payment-receipts.index',['site_id'=>$siteId])" wire:navigate>Phiếu thu tại điểm</flux:button>
    @include('livewire.payments.confirmation')
    @if($result)
        <flux:button :href="route('crm.payment-receipts.show',$result['document_id'])" wire:navigate>Xem phiếu thu đã ghi</flux:button>
    @endif
    @if($preview && $confirmedInput)
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" dusk="debt-collection-preview">
            <div><dt class="text-sm text-zinc-500">Nợ tại điểm trước thu</dt><dd class="font-mono">{{ $preview['debt_before'] }} đ</dd></div>
            <div><dt class="text-sm text-zinc-500">Tiền khách đưa</dt><dd class="font-mono">{{ $preview['amount_tendered'] }} đ</dd></div>
            <div><dt class="text-sm text-zinc-500">Thực thu nợ</dt><dd class="font-mono font-semibold">{{ $preview['retained_amount'] }} đ</dd></div>
            <div><dt class="text-sm text-zinc-500">Trả lại khách</dt><dd class="font-mono">{{ $preview['change_amount'] }} đ</dd></div>
            <div><dt class="text-sm text-zinc-500">Nợ còn lại tại điểm</dt><dd class="font-mono font-semibold">{{ $preview['debt_after'] }} đ</dd></div>
        </dl>
    @elseif(!$confirmedInput)
        @if(($preview['status']??'')==='NO_COLLECTION')<p role="status" class="rounded-lg border border-zinc-300 p-4">Không có khoản cần thu với số tiền này. Chưa tạo phiếu thu.</p>@endif
        @if(!$canReceive)<p role="status">Cần quyền thu tiền và xem khách tại điểm để lập phiếu.</p>
        @else
            <form wire:submit="review" class="max-w-2xl space-y-4">
                <p class="text-sm">Phiếu sẽ ghi tại <strong>{{ $site->name }}</strong>. Đọc lại ca không làm mất nội dung đã nhập.</p>
                <flux:input wire:model.live.debounce.350ms="customerSearch" label="Tìm khách sỉ" placeholder="Tên, mã hoặc số điện thoại"/>
                <flux:select wire:model.live="form.customer_id" label="Khách hàng" required><option value="">Chọn khách sỉ</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->code }} · {{ $customer->name }}{{ $customer->is_active?'':' · Đã ngừng mua' }}</option>@endforeach</flux:select>
                <p class="text-xs text-zinc-500">Hiển thị tối đa 50 khách phù hợp; dùng ô tìm kiếm để chọn đúng hồ sơ.</p>
                <flux:input wire:model="form.amount_tendered" label="Tiền khách đưa (đ)" inputmode="numeric" required/>
                <flux:input wire:model="form.code" label="Mã phiếu (có thể để trống)" maxlength="64"/>
                <flux:textarea wire:model="form.notes" label="Ghi chú" maxlength="1000"/>
                <div class="flex flex-wrap gap-3"><flux:button type="submit" variant="primary" wire:loading.attr="disabled">Xem tiền thu và nợ sau</flux:button><flux:button wire:click="refreshShift" wire:loading.attr="disabled">Đọc lại ca</flux:button></div>
                @if(!$expectedShiftId)<p role="status" class="text-sm text-zinc-500">Điểm chưa có ca tiền đang mở.</p>@endif
            </form>
        @endif
    @endif
</x-crm.financial-command>
