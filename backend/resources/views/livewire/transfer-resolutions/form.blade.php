<div class="min-w-0 w-full space-y-6" dusk="transfer-return-form" data-crm-dirty="true" data-command-source="{{ $this->getId() }}" x-data="{ unresolved: false }" x-on:crm-command-resolved.window="if ($event.detail.source === $el.dataset.commandSource) unresolved = false">
    <a href="{{ $resolution ? route('crm.transfers.returns.show', [$transfer['id'], $resolution['id']]) : route('crm.transfers.show', $transfer['id']) }}" class="crm-document-reference text-sm underline" wire:navigate>← {{ $resolution['code'] ?? $transfer['code'] }}</a>
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">{{ match($kind) {'CREATE'=>'Lập phiếu trả về nguồn', 'RECEIVE'=>'Nguồn xác nhận thực nhận', 'CONFIRM'=>'Nguồn xác minh phần chưa nhận', 'CLOSE'=>'Đích đóng phần chờ nhận'} }}</h1><p class="mt-2 text-sm text-zinc-500">{{ $transfer['destination_site']['name'] }} → {{ $transfer['source_site']['name'] }} · {{ $transfer['code'] }}</p><p class="text-sm text-zinc-500">Ghi nhận tại sạp: <strong class="font-medium">{{ $siteId === $transfer['source_site_id'] ? $transfer['source_site']['name'] : $transfer['destination_site']['name'] }}</strong></p></div></header>
    @if($failure)<p role="alert" class="crm-notice text-sm text-red-700" dusk="return-failure" data-tone="danger">{{ $failure }}</p>@endif
    @if($notice)<p role="status" class="text-sm">{{ $notice }}</p>@endif
    @if($errors->any())<ul role="alert" class="list-inside list-disc text-sm text-red-700">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
    @if(!$canWrite)<p class="crm-notice text-sm" data-tone="warning">Thao tác đang chờ: kiểm tra ca mở, quyền hoặc trạng thái phiếu. Nội dung đang nhập được giữ.</p>@endif
    <div class="flex flex-wrap gap-3"><flux:button wire:click="refreshSource" x-bind:disabled="unresolved || $wire.pending" dusk="return-refresh">Đọc lại nguồn và ca</flux:button><p class="self-center text-xs text-zinc-500">Mã {{ $kind==='RECEIVE' ? 'lần cân' : 'phiếu' }}: {{ $documentRef }}</p></div>
    <aside x-show="unresolved || $wire.pending" x-cloak role="status" class="crm-notice space-y-3" dusk="return-pending" data-tone="warning"><p class="text-sm">Đang giữ yêu cầu để kiểm tra kết quả. Không lập lại phiếu hoặc lần cân khác.</p><flux:button wire:click="lookupResult" wire:loading.attr="disabled" dusk="return-lookup">Tra kết quả</flux:button><flux:button wire:click="retry" wire:loading.attr="disabled" dusk="return-retry">Thử lại cùng yêu cầu</flux:button></aside>
    <div class="crm-form-grid"><form wire:submit="review" class="space-y-4"><fieldset class="space-y-4" x-bind:disabled="unresolved || $wire.pending">
        @if($kind==='CREATE')
            <p class="text-sm leading-6">Chỉ lập trả cho hàng còn ở TRANSIT và có khai báo thiếu. Hàng đã nhận tại đích cần lập điều chuyển mới.</p>
            <label class="block text-sm">Chênh lệch thiếu<select wire:model="form.discrepancy_id" required dusk="return-discrepancy" class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="">Chọn dòng thiếu</option>@foreach($transfer['discrepancies'] as $discrepancy)@if($discrepancy['type']==='SHORT' && $discrepancy['status']==='OPEN')@php($productLine = collect($transfer['lines'])->firstWhere('transfer_line_id', $discrepancy['transfer_line_id']))<option value="{{ $discrepancy['id'] }}">{{ $productLine['product']['name'] ?? '' }} · {{ $productLine['lot']['lot_code'] ?? '' }} · thiếu {{ $discrepancy['unresolved_qty'] }} kg · {{ $discrepancy['reason'] }}</option>@endif @endforeach</select></label>
            <flux:input wire:model="form.qty" label="Kg net gửi trả" inputmode="decimal" required dusk="return-qty"/>
            <flux:input wire:model="form.handed_over_by" label="Người giao hàng trả" required dusk="return-handed-over"/>
            <flux:textarea wire:model="form.reason" label="Lý do và căn cứ gửi trả" rows="3" required dusk="return-reason"/>
        @elseif($kind==='RECEIVE')
            <p class="text-sm">Còn dành cho phiếu: <span class="font-mono">{{ $resolution['reserved_qty'] }} kg</span>. Chỉ nhập số kg thực tế vừa cân nhận.</p>
            <flux:input wire:model="form.qty" label="Kg net thực nhận lần này" inputmode="decimal" required dusk="return-qty"/>
            <label class="block text-sm">Tình trạng hàng<select wire:model="form.condition" dusk="return-condition" class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="SELLABLE">Bán được</option><option value="HOLD">Tạm giữ</option></select></label>
            <flux:textarea wire:model="form.notes" label="Ghi chú lần cân" rows="3" dusk="return-notes"/>
        @elseif($kind==='CONFIRM')
            <p class="text-sm leading-6">Nguồn xác minh còn {{ $resolution['reserved_qty'] }} kg chưa nhận. Xác nhận này không thay đổi tồn; điểm đích sẽ đối chiếu và đóng phần chờ bằng chứng từ riêng.</p>
            <flux:textarea wire:model="form.proof_note" label="Căn cứ xác minh với người giao và điểm đích" rows="5" required dusk="return-proof"/>
        @else
            <p class="text-sm leading-6">Đóng phần chờ {{ $resolution['reserved_qty'] }} kg. Số kg này tiếp tục ở TRANSIT để nhận thường, ghi hao hụt có căn cứ hoặc lập trả lại. Các lần nguồn đã nhận được giữ nguyên.</p>
            <label class="block text-sm">Xác nhận hiện hành của nguồn<select wire:model="form.confirmation_id" required dusk="return-confirmation" class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="">Chọn xác nhận</option>@foreach($resolution['confirmations'] as $confirmation)@if($confirmation['current'])<option value="{{ $confirmation['id'] }}">{{ \App\Livewire\Reports\Payments\ReportDisplay::time($confirmation['confirmed_at']) }} · {{ $confirmation['reserved_qty'] }} kg</option>@endif @endforeach</select></label>
            <flux:textarea wire:model="form.reason" label="Lý do đóng và kết quả đối chiếu với nguồn" rows="4" required dusk="return-reason"/>
        @endif
        <flux:button type="submit" variant="primary" :disabled="!$canWrite" wire:loading.attr="disabled" dusk="return-review">Kiểm tra trước khi xác nhận</flux:button>
    </fieldset></form>
    <aside class="crm-preview-panel space-y-4"><h2 class="text-lg font-semibold">Nội dung cần xác nhận</h2>
        @if($confirmedInput)
            @foreach($confirmedInput as $field=>$value)@if(in_array($field,['qty','handed_over_by','reason','notes','proof_note','condition'],true) && $value !== null && $value !== '')<p class="whitespace-pre-wrap text-sm">{{ ['qty'=>'Số kg', 'handed_over_by'=>'Người giao', 'reason'=>'Lý do', 'notes'=>'Ghi chú', 'proof_note'=>'Căn cứ', 'condition'=>'Tình trạng'][$field] }}: {{ $value }}</p>@endif @endforeach
            <p class="text-sm text-zinc-500">{{ match($kind) {'CREATE'=>'Dành lượng tại TRANSIT, chưa tăng tồn nguồn.', 'RECEIVE'=>'Giảm TRANSIT và tăng đúng lô tại nguồn.', 'CONFIRM'=>'Ghi xác nhận từ điểm nguồn, chưa thay đổi tồn.', 'CLOSE'=>'Giải phóng phần chờ của phiếu, tiếp tục theo dõi tại TRANSIT.'} }}</p>
            @if(!$needsReview)<flux:button wire:click="post" variant="primary" x-on:click="unresolved = true" x-show="!unresolved && !$wire.pending" wire:loading.attr="disabled" dusk="return-post">Xác nhận ghi chứng từ</flux:button>@endif
        @else<p class="text-sm text-zinc-500">Nhập số liệu và kiểm tra nội dung trước khi xác nhận.</p>@endif
    </aside></div>
</div>
