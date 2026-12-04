@if($failure)
<p role="alert" class="crm-notice text-sm text-red-700" data-tone="danger">{{ $failure }}</p>
@endif
@if($errors->any())
<ul role="alert" class="text-sm text-red-700">
@foreach($errors->all() as $error)
<li>{{ $error }}</li>
@endforeach
</ul>
@endif
@if($result)
<p role="status" class="crm-notice" dusk="cash-command-result" data-tone="success">Đã có kết quả xác định · {{ \App\Livewire\Reports\Payments\ReportDisplay::label($result['status']) }} · {{ $result['code'] ?? $result['document_id'] }}</p>
@endif
@if($confirmedInput)
<section class="crm-notice space-y-3" dusk="cash-command-review" data-tone="warning">
    <h2 class="font-semibold">{{ $confirmationTitle }}</h2>
    <p class="text-sm">Kiểm tra đúng người nhận và số thực tế trước khi xác nhận. Nếu chưa rõ đã giao hay chưa, giữ yêu cầu để đối chiếu.</p>
    <p class="text-xs text-zinc-500">Mã yêu cầu: {{ $requestKey }}</p>
    <div class="flex flex-wrap gap-3">
        <flux:button class="crm-wrap-button" wire:click="post" dusk="cash-command-confirm" x-on:click="$dispatch('crm-financial-submit')" wire:loading.attr="disabled" variant="primary">{{ $confirmationLabel }}</flux:button>
        @if(!$pending)
        <flux:button class="crm-wrap-button" wire:click="cancelReview">Quay lại đối chiếu</flux:button>
        @endif
    </div>
</section>
@endif
