<x-crm.financial-command dusk="cash-remittance-create">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Lập lần nộp tiền quản lý</h1><p>Lưu lần nộp trước khi giao tiền. Bước này dành tiền trong quỹ; người nhận tự xác nhận số thực nhận.</p><a class="crm-document-reference underline" href="{{ route('crm.cash-sessions.show',$sessionId) }}" wire:navigate>Xem quỹ nguồn</a></div></header>

    @if($result)
    <flux:button class="crm-wrap-button" :href="route('crm.cash-fund-movements.show',$result['document_id'])" wire:navigate>Mở lần nộp đã lưu</flux:button>
    @else
    <div class="crm-section crm-form-width space-y-4"><flux:select wire:model.live="form.recipient_id" label="Người quản lý nhận tiền" dusk="cash-remittance-recipient"><option value="">Chọn người nhận</option>
    @foreach($people as $person)
        @if($person['id']!==auth()->id())
        <option value="{{ $person['id'] }}">{{ $person['name'] }}</option>
        @endif
    @endforeach
    </flux:select><flux:input wire:model.live="form.amount" inputmode="numeric" label="Số tiền dành cho lần nộp (đ)" dusk="cash-remittance-amount"/><flux:textarea wire:model.live="form.reason" label="Lý do và căn cứ giao tiền" dusk="cash-remittance-reason"/><div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" wire:click="refreshSource">Đọc lại quỹ để đối chiếu</flux:button><flux:button class="crm-wrap-button" wire:click="review" variant="primary" dusk="cash-remittance-review">Đối chiếu trước khi lưu</flux:button></div></div>
    @endif
    @if($preview)
    <section class="crm-notice" dusk="cash-remittance-preview" data-tone="warning"><h2 class="font-semibold">Lần nộp đang xác nhận</h2><p>Sẽ dành {{ \App\Support\Display\MoneyFormatter::currency($confirmedInput['amount']) }}. Chỉ giao sau khi đã có mã lần nộp được lưu.</p><p>{{ $confirmedInput['reason'] }}</p></section>
    @endif
    @include('livewire.cash.command-confirmation',['confirmationTitle'=>'Xác nhận lưu lần nộp trước khi giao','confirmationLabel'=>'Lưu lần nộp và dành tiền'])
</x-crm.financial-command>
