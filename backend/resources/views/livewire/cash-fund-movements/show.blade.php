<div class="min-w-0 w-full space-y-6" dusk="cash-remittance-show">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Nộp quản lý {{ $entry['code'] }}</h1><p>{{ \App\Livewire\Reports\Payments\ReportDisplay::label($entry['status']) }}</p></div></header>
    <dl class="crm-section grid gap-4 sm:grid-cols-2 crm-record-details"><div><dt>Người giao</dt><dd>@include('livewire.cash.actor',['id'=>$entry['giver_id']])</dd></div><div><dt>Người nhận</dt><dd dusk="cash-remittance-receiver">@include('livewire.cash.actor',['id'=>$entry['recipient_id']])</dd></div><div><dt>Số dành trước khi giao</dt><dd>{{ \App\Support\Display\MoneyFormatter::currency($entry['amount']) }}</dd></div><div><dt>Số người nhận đã xác nhận thực nhận</dt><dd dusk="cash-remittance-actual-received">{{ \App\Support\Display\MoneyFormatter::currency($entry['actual_amount'] ?? null, 'Chưa xác nhận') }}</dd></div><div><dt>Người xác nhận thực tế</dt><dd>@include('livewire.cash.actor',['id'=>$entry['confirmed_by']])</dd></div><div><dt>Người hủy sau xác minh chưa giao</dt><dd>@include('livewire.cash.actor',['id'=>$entry['cancelled_by']])</dd></div></dl>
    <p>{{ $entry['reason'] }}</p><p>{{ $entry['finalization_reason'] ?? '' }}</p>
    @if($entry['remainder_not_delivered'])
    <p>Đã xác minh phần còn lại chưa giao; phần dành còn lại được giải phóng, chỉ số thực nhận làm giảm quỹ.</p>
    @endif
    <div class="flex flex-wrap gap-3">
    @if($entry['permissions']['confirm'])
    <flux:button class="crm-wrap-button" :href="route('crm.cash-fund-movements.decision',[$entry['id'],'confirm'])" wire:navigate variant="primary">Tôi xác nhận số thực nhận</flux:button>
    @endif
    @if($entry['permissions']['cancel'])
    <flux:button class="crm-wrap-button" :href="route('crm.cash-fund-movements.decision',[$entry['id'],'cancel'])" wire:navigate>Xác minh chưa giao và hủy</flux:button>
    @endif
    </div>
</div>
