<x-crm.financial-command class="min-w-0 w-full space-y-6" dusk="debt-collection-form">
    @if($siteId === '')
        <h1 class="text-2xl font-semibold">Thu nợ riêng</h1>
        <x-crm.command-site-picker :sites="$creationSites" />
    @else
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Thu nợ · {{ $site->name }}</h1>
        <p class="mt-2 text-sm text-zinc-500">Thu vào nợ cộng dồn của khách tại điểm này. Tiền dư được trả lại khách.</p></div></header>
    <flux:button class="crm-wrap-button" :href="route('crm.payment-receipts.index',['site_id'=>$siteId])" wire:navigate>Phiếu thu tại điểm</flux:button>
    @if($result)
        <flux:button class="crm-wrap-button" :href="route('crm.payment-receipts.show',$result['document_id'])" wire:navigate>Xem phiếu thu đã ghi</flux:button>
    @endif
    @if($preview && $confirmedInput)
        @php($selectedCustomer = $customers->firstWhere('id', $confirmedInput['customer_id']))
        @if($selectedCustomer)<p class="crm-document-reference text-sm" dusk="debt-collection-customer-review">Thu nợ của <strong>{{ $selectedCustomer->code }} · {{ $selectedCustomer->name }}</strong> tại {{ $site->name }}.</p>@endif
        <dl class="crm-receipt-summary grid gap-4 sm:grid-cols-2 lg:grid-cols-3" dusk="debt-collection-preview">
            <div><dt class="text-sm text-zinc-500">Nợ tại điểm trước thu</dt><dd class="font-mono">{{ \App\Support\Display\MoneyFormatter::format($preview['debt_before']) }} đ</dd></div>
            <div><dt class="text-sm text-zinc-500">Tiền khách đưa</dt><dd class="font-mono">{{ \App\Support\Display\MoneyFormatter::format($preview['amount_tendered']) }} đ</dd></div>
            <div><dt class="text-sm text-zinc-500">Thực thu nợ</dt><dd class="font-mono font-semibold">{{ \App\Support\Display\MoneyFormatter::format($preview['retained_amount']) }} đ</dd></div>
            <div><dt class="text-sm text-zinc-500">Trả lại khách</dt><dd class="font-mono">{{ \App\Support\Display\MoneyFormatter::format($preview['change_amount']) }} đ</dd></div>
            <div><dt class="text-sm text-zinc-500">Nợ còn lại tại điểm</dt><dd class="font-mono font-semibold">{{ \App\Support\Display\MoneyFormatter::format($preview['debt_after']) }} đ</dd></div>
        </dl>
    @elseif(!$confirmedInput)
        @if(($preview['status']??'')==='NO_COLLECTION')<p role="status" class="crm-notice">Không có khoản cần thu với số tiền này. Chưa tạo phiếu thu.</p>@endif
        @if(!$canReceive)<p role="status">Cần quyền thu tiền và xem khách tại điểm để lập phiếu.</p>
        @else
            <form wire:submit="review" class="crm-section crm-form-width space-y-4">
                <p class="text-sm">Phiếu sẽ ghi tại <strong>{{ $site->name }}</strong>. Đọc lại ca không làm mất nội dung đã nhập.</p>
                <flux:input wire:model.live.debounce.350ms="customerSearch" label="Tìm khách sỉ" dusk="debt-customer-search" placeholder="Tên, mã hoặc số điện thoại"/>
                <flux:select wire:model.live="form.customer_id" label="Khách hàng" dusk="debt-customer" required><option value="">Chọn khách sỉ</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->code }} · {{ $customer->name }}{{ $customer->is_active?'':' · Đã ngừng mua' }}</option>@endforeach</flux:select>
                <p class="text-xs text-zinc-500">Hiển thị tối đa 50 khách phù hợp; dùng ô tìm kiếm để chọn đúng hồ sơ.</p>
                <x-crm.money-input wire:model="form.amount_tendered" label="Tiền khách đưa (đ)" dusk="debt-amount-tendered" inputmode="numeric" required/>
                <flux:input wire:model="form.code" label="Mã phiếu (có thể để trống)" dusk="debt-code" maxlength="64"/>
                <flux:textarea wire:model="form.notes" label="Ghi chú" dusk="debt-notes" maxlength="1000"/>
                <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" type="submit" variant="primary" wire:loading.attr="disabled" dusk="debt-review">Xem tiền thu và nợ sau</flux:button><flux:button class="crm-wrap-button" wire:click="refreshShift" wire:loading.attr="disabled" dusk="debt-refresh">Đọc lại ca</flux:button></div>
                @if(!$expectedShiftId)<p role="status" class="text-sm text-zinc-500">Điểm chưa có ca tiền đang mở.</p>@endif
            </form>
        @endif
    @endif
    @include('livewire.payments.confirmation')
    @endif
</x-crm.financial-command>
