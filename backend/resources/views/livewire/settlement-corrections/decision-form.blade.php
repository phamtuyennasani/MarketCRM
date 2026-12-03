<x-crm.financial-command dusk="correction-decision">
    <header class="space-y-2"><h1 class="text-2xl font-semibold">{{ $decision==='approve'?'Duyệt sửa':'Từ chối sửa' }} · {{ $entry['code'] }}</h1><flux:button :href="route('crm.settlement-corrections.show',$correctionId)" wire:navigate>Xem yêu cầu</flux:button></header>
    @include('livewire.settlement-corrections.state',['settlement'=>$entry['settlement']])
    <p class="whitespace-pre-line">Căn cứ yêu cầu: {{ $entry['reason'] }}</p>
    @include('livewire.payments.confirmation')
    @if($result)<p>Đã có kết quả {{ $result['status'] }}. <a class="underline" href="{{ route('crm.settlement-corrections.show',$correctionId) }}" wire:navigate>Xem trạng thái hiện tại</a></p> @endif
    @if($entry['permissions']['correct'] && $entry['status']==='PENDING_APPROVAL')<div class="max-w-2xl space-y-4">@if($decision==='reject')<flux:textarea wire:model.live="form.reason" label="Lý do từ chối" rows="3" dusk="correction-rejection-reason"/> @else<p class="text-sm">Duyệt dùng ca hiện tại; ca lập yêu cầu gốc được giữ nguyên.</p><flux:button wire:click="refreshSource">Đọc lại ca hiện tại</flux:button> @endif<flux:button wire:click="review" variant="primary" dusk="correction-decision-review">{{ $decision==='approve'?'Đối chiếu trước khi duyệt':'Kiểm tra từ chối' }}</flux:button></div> @endif
    @include('livewire.settlement-corrections.preview')
    @if(isset($preview['rejection_reason']))<p>Lý do sẽ ghi: {{ $preview['rejection_reason'] }}</p> @endif
</x-crm.financial-command>
