@if($failure)<p role="alert" class="crm-notice text-sm" data-tone="danger">{{ $failure }}</p>@endif
@if($errors->any())<ul role="alert" class="text-sm text-red-700">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
@if($result)
    <p role="status" class="crm-notice text-sm" data-tone="success">Đã ghi nhận thành công. Mã chứng từ: <span class="font-mono">{{ $result['document_id'] }}</span></p>
@endif
@if($confirmedInput)
    <section class="crm-section space-y-3" aria-label="Nội dung xác nhận">
        <h2 class="font-semibold">Kiểm tra trước khi ghi sổ</h2>
        @if(isset($confirmedInput['opening_amount']))<p>Nợ đầu đã đối chiếu: <strong>{{ \App\Support\Display\MoneyFormatter::format($confirmedInput['opening_amount']) }} đ</strong></p>@endif
        @if(isset($confirmedInput['confirmed_amount']))<p>Tiền đã thực nhận: <strong>{{ \App\Support\Display\MoneyFormatter::format($confirmedInput['confirmed_amount']) }} đ</strong></p>@endif
        @if(isset($confirmedInput['code']))<p class="crm-document-reference">Mã chứng từ: {{ $confirmedInput['code'] }}</p>@endif
        @if(isset($confirmedInput['source_note']))<p>Căn cứ: {{ $confirmedInput['source_note'] }}</p>@endif
        @if(isset($confirmedInput['evidence_note']))<p>Căn cứ nhận tiền: {{ $confirmedInput['evidence_note'] }}</p>@endif
        @if(isset($confirmedInput['cash_source_id']))<p>Nguồn tiền: <span class="font-mono">{{ $confirmedInput['cash_source_id'] }}</span>. Dùng trọn số đã xác nhận của nguồn này.</p>@endif
        @if($pending)<p class="text-sm">Chưa xác định kết quả. Thử lại cùng mã yêu cầu đang giữ.</p>@endif
        <p class="text-xs text-zinc-500">Mã yêu cầu: {{ $requestKey }}</p>
        <div class="flex flex-wrap gap-3">
            <flux:button class="crm-wrap-button" wire:click="post" dusk="financial-command-confirm" x-on:click="$dispatch('crm-financial-submit')" wire:loading.attr="disabled" variant="primary">{{ $pending ? 'Tra hoặc thử lại' : 'Xác nhận ghi sổ' }}</flux:button>
            @if(!$pending)<flux:button class="crm-wrap-button" wire:click="cancelReview">Quay lại chỉnh</flux:button>@endif
        </div>
    </section>
@endif
