<x-crm.financial-command dusk="cash-remittance-create">
    <header class="space-y-2"><h1 class="text-2xl font-semibold">Lập lần nộp tiền quản lý</h1><p>Lưu lần nộp trước khi giao tiền. Bước này dành tiền trong quỹ; người nhận tự xác nhận số thực nhận.</p><a class="underline" href="{{ route('crm.cash-sessions.show',$sessionId) }}" wire:navigate>Xem quỹ nguồn</a></header>
    @include('livewire.cash.command-confirmation',['confirmationTitle'=>'Xác nhận lưu lần nộp trước khi giao','confirmationLabel'=>'Lưu lần nộp và dành tiền'])
    @if($result)
    <flux:button :href="route('crm.cash-fund-movements.show',$result['document_id'])" wire:navigate>Mở lần nộp đã lưu</flux:button>
    @else
    <div class="max-w-2xl space-y-4"><flux:select wire:model.live="form.recipient_id" label="Người quản lý nhận tiền" dusk="cash-remittance-recipient"><option value="">Chọn người nhận</option>
    @foreach($people as $person)
        @if($person['id']!==auth()->id())
        <option value="{{ $person['id'] }}">{{ $person['name'] }}</option>
        @endif
    @endforeach
    </flux:select><flux:input wire:model.live="form.amount" inputmode="numeric" label="Số tiền dành cho lần nộp (đ)" dusk="cash-remittance-amount"/><flux:textarea wire:model.live="form.reason" label="Lý do và căn cứ giao tiền" dusk="cash-remittance-reason"/><div class="flex flex-wrap gap-3"><flux:button wire:click="refreshSource">Đọc lại quỹ để đối chiếu</flux:button><flux:button wire:click="review" variant="primary" dusk="cash-remittance-review">Đối chiếu trước khi lưu</flux:button></div></div>
    @endif
    @if($preview)
    <section class="rounded-lg border p-4" dusk="cash-remittance-preview"><h2 class="font-semibold">Lần nộp đang xác nhận</h2><p>Sẽ dành {{ $confirmedInput['amount'] }} đ. Chỉ giao sau khi đã có mã lần nộp được lưu.</p><p>{{ $confirmedInput['reason'] }}</p></section>
    @endif
</x-crm.financial-command>
