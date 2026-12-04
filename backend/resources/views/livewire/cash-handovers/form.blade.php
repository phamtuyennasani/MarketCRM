<x-crm.financial-command dusk="cash-handover-form">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">{{ $decision==='create'?'Lập bàn giao quỹ':($decision==='send'?'Gửi phân bổ bàn giao':'Nhập phân bổ bàn giao') }}</h1><p>{{ $entry['code'] }} · Số đã thực đếm {{ \App\Support\Display\MoneyFormatter::format($entry['counted_amount']) }} đ</p><p>Gửi phân bổ giữ nguyên số giao dự kiến. Người nhận tự xác nhận từng phần thực nhận sau đó.</p></div></header>

    @if($result)
    <flux:button class="crm-wrap-button" :href="route('crm.cash-handovers.show',$result['document_id'])" wire:navigate>Mở bàn giao đã lưu</flux:button>
    @else
        @if($decision!=='create')
        <div class="space-y-4">
        @foreach($form['lines'] as $i=>$line)
        <section class="crm-section grid gap-3 sm:grid-cols-3" wire:key="allocation-{{ $i }}">
            <flux:select wire:model.live="form.lines.{{ $i }}.destination_type" label="Phân bổ"><option value="NEXT_SHIFT">Để lại ca tiếp theo</option><option value="MANAGER">Nộp quản lý</option><option value="RETAINED">Người cũ còn giữ</option></flux:select>
            <flux:select wire:model.live="form.lines.{{ $i }}.recipient_id" label="Người nhận / người giữ"><option value="">Chọn nhân sự</option>
            @foreach($people as $person)
            <option value="{{ $person['id'] }}">{{ $person['name'] }}</option>
            @endforeach
            </flux:select>
            <flux:input wire:model.live="form.lines.{{ $i }}.amount" inputmode="numeric" label="Số dự kiến (đ)"/>
            <flux:button class="crm-wrap-button" wire:click="removeLine({{ $i }})">Bỏ phần phân bổ</flux:button>
        </section>
        @endforeach
        <flux:button class="crm-wrap-button" wire:click="addLine" dusk="cash-handover-add-line">Thêm phần phân bổ</flux:button>
        </div>
        @endif
        <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" wire:click="refreshSource">Đọc lại phiên bản</flux:button><flux:button class="crm-wrap-button" wire:click="review" variant="primary" dusk="cash-handover-review">Đối chiếu trước khi lưu/gửi</flux:button></div>
    @endif
    @if($preview)
    <section class="crm-notice space-y-2" dusk="cash-handover-preview" data-tone="warning"><h2 class="font-semibold">Phân bổ đang xác nhận</h2><p>Tổng thực đếm: {{ \App\Support\Display\MoneyFormatter::currency($preview['counted_amount']) }}</p>
    @foreach($preview['lines'] as $line)
    <p>{{ \App\Livewire\Reports\Payments\ReportDisplay::label($line['destination_type']) }} · {{ collect($people)->firstWhere('id',$line['recipient_id'])['name'] ?? 'Nhân sự đã chọn' }} · {{ \App\Support\Display\MoneyFormatter::currency($line['amount']) }}</p>
    @endforeach
    </section>
    @endif
    @include('livewire.cash.command-confirmation',['confirmationTitle'=>'Đối chiếu phân bổ bàn giao','confirmationLabel'=>$decision==='send'?'Gửi phân bổ đã đối chiếu':'Lưu chứng từ bàn giao'])
</x-crm.financial-command>
