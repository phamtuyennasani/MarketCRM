@if($failure)
<p role="alert" class="rounded-lg border border-red-300 p-3 text-sm text-red-700">{{ $failure }}</p>
@endif
@if($errors->any())
<ul role="alert" class="text-sm text-red-700">
@foreach($errors->all() as $error)
<li>{{ $error }}</li>
@endforeach
</ul>
@endif
@if($result)
<p role="status" class="rounded-lg border border-emerald-300 p-3" dusk="cash-command-result">Đã có kết quả xác định · {{ $result['status'] }} · {{ $result['code'] ?? $result['document_id'] }}</p>
@endif
@if($confirmedInput)
<section class="space-y-3 rounded-lg border border-amber-300 p-4" dusk="cash-command-review">
    <h2 class="font-semibold">{{ $confirmationTitle }}</h2>
    <p class="text-sm">Kiểm tra đúng người nhận và số thực tế trước khi xác nhận. Nếu chưa rõ đã giao hay chưa, giữ yêu cầu để đối chiếu.</p>
    <p class="text-xs text-zinc-500">Mã yêu cầu: {{ $requestKey }}</p>
    <div class="flex flex-wrap gap-3">
        <flux:button wire:click="post" dusk="cash-command-confirm" x-on:click="$dispatch('crm-financial-submit')" wire:loading.attr="disabled" variant="primary">{{ $confirmationLabel }}</flux:button>
        @if(!$pending)
        <flux:button wire:click="cancelReview">Quay lại đối chiếu</flux:button>
        @endif
    </div>
</section>
@endif
