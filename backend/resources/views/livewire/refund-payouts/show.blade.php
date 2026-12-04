<div class="min-w-0 w-full space-y-6" dusk="refund-payout-show">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Lần giao tiền · {{ $entry['code'] }}</h1><p>{{ match($entry['status']) {'POSTED'=>'Đã ghi nhận số thực giao','CANCELLED'=>'Đã xác minh chưa giao và hủy',default=>'Chờ xác minh việc giao tiền'} }}</p>@include('livewire.refund-payouts.recipient',['recipient'=>$entry['recipient']])</div></header>
    <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" :href="route('crm.refund-obligations.show',$entry['obligation_id'])" wire:navigate>Xem khoản phải hoàn</flux:button>@if($entry['permissions']['confirm'])<flux:button class="crm-wrap-button" :href="route('crm.refund-payouts.decision',[$entry['id'],'confirm'])" variant="primary" wire:navigate>Xác nhận số thực giao</flux:button>
@endif
 @if($entry['permissions']['cancel'])<flux:button class="crm-wrap-button" :href="route('crm.refund-payouts.decision',[$entry['id'],'cancel'])" wire:navigate>Xác minh chưa giao và hủy</flux:button>
@endif
</div>
    <section class="space-y-3"><h2 class="font-semibold">Lần giao đã lưu</h2><dl class="crm-record-details grid gap-4 sm:grid-cols-2"><div><dt class="text-sm text-zinc-500">Số đã dành cho lần giao</dt><dd class="font-mono text-lg">{{ \App\Support\Display\MoneyFormatter::format($entry['amount']) }} đ</dd></div><div><dt class="text-sm text-zinc-500">Lưu lúc</dt><dd>{{ \App\Livewire\Reports\Payments\ReportDisplay::time($entry['created_at']) }}</dd></div>@if(isset($entry['delivery_reference']))<div><dt class="text-sm text-zinc-500">Mã đối chiếu giao tiền</dt><dd>{{ $entry['delivery_reference'] }}</dd></div>
@endif
</dl></section>
    <section class="space-y-3"><h2 class="font-semibold">Người xử lý lần giao</h2><dl class="crm-record-details grid gap-4 sm:grid-cols-2">
        @foreach(['cashier_id'=>['Người phụ trách giao tiền','refund-intent-cashier'],'created_by'=>['Người lập lần giao','refund-intent-creator'],'finalized_by'=>['Người ghi kết quả','refund-intent-finalizer'],'cancelled_by'=>['Người xác nhận hủy','refund-intent-canceller']] as $field=>$label)
            @if($entry[$field] !== null)
                <div><dt class="text-sm text-zinc-500">{{ $label[0] }}</dt><dd dusk="{{ $label[1] }}">{{ $actors[$entry[$field]] ?? 'Chưa có tên người dùng' }}<span class="block break-all font-mono text-xs text-zinc-500">Mã người dùng: {{ $entry[$field] }}</span></dd></div>
            @endif
        @endforeach
    </dl></section>
    @if($entry['status']==='PENDING_CONFIRMATION')<p class="crm-notice" data-tone="warning">Giữ lần giao này chờ xác minh nếu chưa rõ tiền đã giao hay chưa. Chỉ người phụ trách lần giao được xác nhận số đã thực giao; việc hủy cần căn cứ chưa giao tiền.</p>
@endif

    @if($entry['payout'] ?? null)<section class="space-y-3" dusk="refund-actual-payout"><h2 class="font-semibold">Số thực giao đã ghi</h2><p>Phiếu {{ $entry['payout']['code'] }} · <strong class="font-mono">{{ \App\Support\Display\MoneyFormatter::format($entry['payout']['amount']) }} đ</strong> · {{ \App\Livewire\Reports\Payments\ReportDisplay::time($entry['payout']['posted_at']) }}</p><p dusk="refund-actual-cashier">Người thực giao: {{ $actors[$entry['payout']['cashier_id']] ?? 'Chưa có tên người dùng' }}<span class="block break-all font-mono text-xs text-zinc-500">Mã người dùng: {{ $entry['payout']['cashier_id'] }}</span></p>@if($entry['payout']['remainder_not_delivered'])<p>Đã xác minh phần còn lại của lần giao chưa được giao. Phần này có thể lập lần giao mới sau khi đối chiếu.</p><p class="crm-document-reference whitespace-pre-line">Căn cứ: {{ $entry['payout']['remainder_reason'] }}</p>
@else
<p>Đã giao đủ số tiền của lần giao đã lưu.</p>
@endif
</section>
@endif

    @if($entry['status']==='CANCELLED')<section class="space-y-3"><h2 class="font-semibold">Đã xác minh chưa giao tiền</h2><p class="crm-document-reference whitespace-pre-line">{{ $entry['finalization_reason'] }}</p><p>Số đã dành cho lần này đã được giải phóng. Thao tác hủy không ghi một khoản thực chi.</p><p>{{ \App\Livewire\Reports\Payments\ReportDisplay::time($entry['finalized_at']) }}</p></section>
@endif

</div>
