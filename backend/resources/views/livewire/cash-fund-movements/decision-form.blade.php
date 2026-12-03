<x-crm.financial-command dusk="cash-remittance-decision">
    <header class="space-y-2"><h1 class="text-2xl font-semibold">{{ $decision==='confirm'?'Người nhận xác nhận tiền thực nhận':'Xác minh chưa giao và hủy lần nộp' }}</h1><p>{{ $entry['code'] }} · Dự kiến giao {{ $entry['amount'] }} đ</p><a class="underline" href="{{ route('crm.cash-fund-movements.show',$movementId) }}" wire:navigate>Xem chứng từ nộp tiền</a></header>
    <dl class="grid gap-4 rounded-lg border p-4 sm:grid-cols-2" dusk="cash-remittance-decision-parties">
        <div><dt>Người giao khoản tiền này</dt><dd dusk="cash-remittance-decision-giver">@include('livewire.cash.actor',['id'=>$entry['giver_id']])</dd></div>
        <div><dt>Người nhận tự xác nhận thực tế</dt><dd dusk="cash-remittance-decision-recipient">@include('livewire.cash.actor',['id'=>$entry['recipient_id']])</dd></div>
    </dl>
    @include('livewire.cash.command-confirmation',['confirmationTitle'=>'Đối chiếu việc giao nhận thực tế','confirmationLabel'=>$decision==='confirm'?'Tôi xác nhận số tiền đã thực nhận':'Xác nhận chưa giao và hủy'])
    @if(!$result)
    <div class="max-w-2xl space-y-4">
        @if($decision==='confirm')
        <flux:input wire:model.live="form.actual_amount" inputmode="numeric" label="Số tiền tôi đã thực nhận (đ)" dusk="cash-remittance-actual"/><flux:checkbox wire:model.live="form.remainder_not_delivered" label="Nếu nhận một phần: đã xác minh toàn bộ phần còn lại chưa giao" dusk="cash-remittance-remainder"/>
        @else
        <flux:checkbox wire:model.live="form.confirmed_not_delivered" label="Đã xác minh toàn bộ số tiền chưa giao" dusk="cash-remittance-undelivered"/>
        @endif
        <flux:textarea wire:model.live="form.reason" label="Căn cứ xác minh giao nhận" dusk="cash-remittance-decision-reason"/>
        <p class="text-sm text-zinc-500">Khi chưa rõ đã giao hay chưa, giữ nguyên trạng thái chờ để đối chiếu. Không hủy để vượt bước kiểm đếm.</p><flux:button wire:click="review" variant="primary" dusk="cash-remittance-decision-review">Đối chiếu sự việc trước khi xác nhận</flux:button>
    </div>
    @endif
    @if($preview)
    <p class="rounded-lg border p-4" dusk="cash-remittance-decision-preview">{{ $decision==='confirm'?'Số thực nhận đang xác nhận: '.$confirmedInput['actual_amount'].' đ':'Đã xác minh chưa giao; sẽ giải phóng phần tiền đang dành.' }} {{ $confirmedInput['reason'] }}</p>
    @endif
</x-crm.financial-command>
