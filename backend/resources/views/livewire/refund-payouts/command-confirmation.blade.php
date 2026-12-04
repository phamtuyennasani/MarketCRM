@if($failure)<p role="alert" class="crm-notice text-sm text-red-700" data-tone="danger">{{ $failure }}</p> @endif
@if($errors->any())<ul role="alert" class="text-sm text-red-700">@foreach($errors->all() as $error)<li>{{ $error }}</li> @endforeach</ul> @endif
@if($result)<p role="status" class="crm-notice crm-document-reference" data-tone="success">Đã có kết quả: {{ $result['code'] }}.</p> @endif
@if($confirmedInput)
    <section class="crm-section space-y-3" aria-label="Nội dung xác nhận">
        <h2 class="font-semibold">{{ $confirmationTitle }}</h2>
        <p class="text-xs text-zinc-500">Mã yêu cầu: {{ $requestKey }}</p>
        <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" wire:click="post" dusk="financial-command-confirm" x-on:click="$dispatch('crm-financial-submit')" wire:loading.attr="disabled" variant="primary">{{ $confirmationLabel }}</flux:button>@if(!$pending)<flux:button class="crm-wrap-button" wire:click="cancelReview">Quay lại đối chiếu</flux:button> @endif</div>
    </section>
@endif
