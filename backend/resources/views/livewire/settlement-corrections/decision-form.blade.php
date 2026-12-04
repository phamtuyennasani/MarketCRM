<x-crm.financial-command dusk="correction-decision">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">{{ $decision==='approve'?'Duyệt sửa':'Từ chối sửa' }} · {{ $entry['code'] }}</h1><flux:button class="crm-wrap-button" :href="route('crm.settlement-corrections.show',$correctionId)" wire:navigate>Xem yêu cầu</flux:button></div></header>
    @include('livewire.settlement-corrections.state',['settlement'=>$entry['settlement']])
    <p class="whitespace-pre-line">Căn cứ yêu cầu: {{ $entry['reason'] }}</p>
    @if($result)<p>Đã có kết quả {{ \App\Livewire\Reports\Payments\ReportDisplay::label($result['status']) }}. <a class="crm-document-reference underline" href="{{ route('crm.settlement-corrections.show',$correctionId) }}" wire:navigate>Xem trạng thái hiện tại</a></p> @endif
    @if($entry['permissions']['correct'] && $entry['status']==='PENDING_APPROVAL')<div class="crm-section crm-form-width space-y-4">@if($decision==='reject')<flux:textarea wire:model.live="form.reason" label="Lý do từ chối" rows="3" dusk="correction-rejection-reason"/> @else<p class="text-sm">Duyệt dùng ca hiện tại; ca lập yêu cầu gốc được giữ nguyên.</p><flux:button class="crm-wrap-button" wire:click="refreshSource">Đọc lại ca hiện tại</flux:button> @endif<flux:button class="crm-wrap-button" wire:click="review" variant="primary" dusk="correction-decision-review">{{ $decision==='approve'?'Đối chiếu trước khi duyệt':'Kiểm tra từ chối' }}</flux:button></div> @endif
    @include('livewire.settlement-corrections.preview')
    @if(isset($preview['rejection_reason']))<p>Lý do sẽ ghi: {{ $preview['rejection_reason'] }}</p> @endif
    @include('livewire.payments.confirmation')
</x-crm.financial-command>
