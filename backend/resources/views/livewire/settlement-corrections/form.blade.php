<x-crm.financial-command dusk="correction-form">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Lập yêu cầu sửa · {{ $entry['code'] }}</h1><p class="text-sm text-zinc-500">Xác minh lại lần nhận tiền cũ. Yêu cầu chỉ đổi số liệu khi được duyệt.</p><flux:button class="crm-wrap-button" :href="route('crm.payment-receipts.show',$receiptId)" wire:navigate>Phiếu thu gốc</flux:button></div></header>
    @include('livewire.settlement-corrections.state',['settlement'=>$entry])
    @if($result)<flux:button class="crm-wrap-button" :href="route('crm.settlement-corrections.show',$result['correction_id'])" wire:navigate>Xem trạng thái hiện tại của yêu cầu</flux:button> @endif
    @if($entry['permissions']['correct'])<div class="crm-section crm-form-width space-y-4">
        <flux:select wire:model.live="form.kind" label="Nội dung sửa" dusk="correction-kind"><option value="AMOUNT">Số tiền thực nhận ở lần cũ</option>@if($entry['receipt_kind']==='DEBT_COLLECTION')<option value="CUSTOMER">Phân bổ thu nợ sang khách đúng</option> @endif</flux:select>
        @if($entry['receipt_kind']==='DEBT_COLLECTION')<flux:select wire:model.live="form.selected_segment_id" label="Phần thu nợ cần sửa" dusk="correction-segment"><option value="">Không chọn (chỉ dùng khi thực giữ hiện tại bằng 0)</option>@foreach($entry['attributions'] as $part)@if($part['selectable'])<option value="{{ $part['id'] }}">{{ $part['customer']['name']??'Ẩn theo quyền' }} · {{ \App\Support\Display\MoneyFormatter::format($part['amount']) }} đ</option> @endif @endforeach</flux:select> @endif
        @if(($form['kind']??'AMOUNT')==='CUSTOMER')
            @if($entry['permissions']['customers_view'])<flux:input wire:model.live.debounce.300ms="customerSearch" label="Tìm khách đúng"/><flux:select wire:model.live="form.correct_customer_id" label="Khách đúng" dusk="correction-customer"><option value="">Chọn khách</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->code }} · {{ $customer->name }}{{ $customer->is_active?'':' · Ngừng hoạt động' }}</option> @endforeach</flux:select> @else<p>Cần quyền xem khách để sửa người nhận khoản thu.</p> @endif
            <x-crm.money-input wire:model.live="form.correction_amount" label="Số tiền chuyển sang khách đúng (đ)" inputmode="numeric" dusk="correction-amount"/>
        @else
            <x-crm.money-input wire:model.live="form.amount_tendered" label="Tiền thực nhận ở lần cũ (đ)" inputmode="numeric" dusk="correction-tendered"/>
            <x-crm.money-input wire:model.live="form.actual_historical_change" label="Tiền thừa đã thực trả ở lần cũ (đ)" inputmode="numeric" dusk="correction-change"/>
            <flux:input wire:model.live="form.recipient_reference" label="Thông tin người nhận hoàn nếu không có hồ sơ khách"/>
        @endif
        <flux:textarea wire:model.live="form.reason" label="Lý do và căn cứ đối chiếu" rows="3" dusk="correction-reason"/>
        <p class="text-sm text-zinc-500">Phiên bản nguồn đã chọn: {{ $expectedSourceVersion }}. @if(!$expectedShiftId)Chưa có ca tiền đang mở. @endif</p><div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" wire:click="refreshSource">Đọc lại nguồn và ca</flux:button><flux:button class="crm-wrap-button" wire:click="review" variant="primary" dusk="correction-review">Đối chiếu trước khi gửi</flux:button></div>
    </div> @else<p>Bạn chỉ có quyền xem lịch sử.</p> @endif
    @include('livewire.settlement-corrections.preview')
    @include('livewire.payments.confirmation')
</x-crm.financial-command>
