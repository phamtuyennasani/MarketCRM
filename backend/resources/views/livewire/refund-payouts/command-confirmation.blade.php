@if($failure)<p role="alert" class="rounded-lg border border-red-300 p-3 text-sm text-red-700">{{ $failure }}</p> @endif
@if($errors->any())<ul role="alert" class="text-sm text-red-700">@foreach($errors->all() as $error)<li>{{ $error }}</li> @endforeach</ul> @endif
@if($result)<p role="status" class="rounded-lg border border-emerald-300 p-3">Đã có kết quả: {{ $result['code'] }}.</p> @endif
@if($confirmedInput)
    <section class="space-y-3 rounded-lg border border-zinc-300 p-4 dark:border-zinc-700">
        <h2 class="font-semibold">{{ $confirmationTitle }}</h2>
        <p class="text-xs text-zinc-500">Mã yêu cầu: {{ $requestKey }}</p>
        <div class="flex flex-wrap gap-3"><flux:button wire:click="post" dusk="financial-command-confirm" x-on:click="$dispatch('crm-financial-submit')" wire:loading.attr="disabled" variant="primary">{{ $confirmationLabel }}</flux:button>@if(!$pending)<flux:button wire:click="cancelReview">Quay lại đối chiếu</flux:button> @endif</div>
    </section>
@endif
