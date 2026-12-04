<x-crm.financial-command dusk="cash-handover-line-form">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">{{ match($decision) {'receive'=>'Xác nhận tiền thực nhận','release'=>'Giao tiếp phần còn giữ','dispute'=>'Báo nhận thiếu hoặc tranh chấp',default=>'Ghi nhận xử lý trách nhiệm'} }}</h1><p>{{ $entry['handover_code'] }} · Phần {{ $entry['line_no'] }}</p><p>Đã nhận {{ \App\Support\Display\MoneyFormatter::currency($entry['accepted_amount']) }} · Đã giải trình {{ \App\Support\Display\MoneyFormatter::currency($entry['documented_amount']) }} · Còn trách nhiệm {{ \App\Support\Display\MoneyFormatter::currency($entry['outstanding_amount']) }}</p><p>Người giao: @include('livewire.cash.actor',['id'=>$entry['giver_id']])</p><p>Người nhận: @include('livewire.cash.actor',['id'=>$entry['recipient_id']])</p></div></header>

    @if($result)
    <flux:button class="crm-wrap-button" :href="route('crm.cash-handovers.show',$entry['handover_id'])" wire:navigate>Xem lịch sử bàn giao</flux:button>
    @else
    <div class="crm-section crm-form-width space-y-4">
        <flux:input wire:model.live="form.{{ $decision==='receive'?'actual_amount':'amount' }}" inputmode="numeric" :label="$decision==='receive'?'Số tiền tôi đã thực nhận lần này (đ)':'Số tiền của chứng từ này (đ)'" dusk="cash-handover-line-amount"/>
        @if($decision==='release')
        <flux:select wire:model.live="form.destination_type" label="Chuyển phần còn giữ đến"><option value="NEXT_SHIFT">Ca tiếp theo</option><option value="MANAGER">Quản lý</option></flux:select>
        <flux:select wire:model.live="form.recipient_id" label="Người nhận"><option value="">Chọn nhân sự</option>
        @foreach($people as $person)
        <option value="{{ $person['id'] }}">{{ $person['name'] }}</option>
        @endforeach
        </flux:select>
        @endif
        @if($decision==='resolve')
        <flux:select wire:model.live="form.responsible_user_id" label="Người chịu trách nhiệm"><option value="">Chọn nhân sự</option>
        @foreach($people as $person)
        <option value="{{ $person['id'] }}">{{ $person['name'] }}</option>
        @endforeach
        </flux:select><p class="text-sm">Giấy xử lý trách nhiệm không được coi là đã nhận tiền, không cấp nguồn quỹ.</p>
        @endif
        @if($decision==='receive')
        <flux:checkbox wire:model.live="form.same_keeper_recount" dusk="cash-handover-same-keeper" label="Cùng người giữ qua hai ca: tôi đã đếm lại và xác nhận chuyển trách nhiệm"/>
        @endif
        @if(in_array($decision,['dispute','resolve'],true))
        <flux:textarea wire:model.live="form.reason" label="Lý do và nội dung xử lý"/>
        @endif
        @if($decision!=='release')
        <flux:textarea wire:model.live="form.evidence_note" label="Căn cứ đối chiếu sự việc" dusk="cash-handover-evidence"/>
        @endif
        <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" wire:click="refreshSource">Đọc lại phần còn trách nhiệm</flux:button><flux:button class="crm-wrap-button" wire:click="review" variant="primary" dusk="cash-handover-line-review">Đối chiếu trước khi ghi nhận</flux:button></div>
    </div>
    @endif
    @if($preview)
    <p class="crm-notice" dusk="cash-handover-line-preview" data-tone="warning">Số tiền đang xác nhận: <strong>{{ \App\Support\Display\MoneyFormatter::currency($preview['amount']) }}</strong>. {{ $preview['reason'] ?? '' }}</p>
    @endif
    @include('livewire.cash.command-confirmation',['confirmationTitle'=>'Đối chiếu sự việc và số tiền','confirmationLabel'=>$decision==='receive'?'Tôi xác nhận số tiền đã thực nhận':'Ghi nhận chứng từ đã đối chiếu'])
</x-crm.financial-command>
