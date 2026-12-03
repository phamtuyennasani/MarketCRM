<x-crm.financial-command class="min-w-0 w-full space-y-6" dusk="cash-session-show">
    <header class="border-b border-zinc-200 pb-6 dark:border-zinc-800"><h1 class="text-2xl font-semibold">Lịch sử quỹ tiền mặt</h1><p class="mt-2">Tiền đầu ca: {{ \App\Support\Display\MoneyFormatter::format($entry['opening_amount']) }} đ · Số dư theo sổ: <strong>{{ \App\Support\Display\MoneyFormatter::format($entry['posted_balance']) }} đ</strong></p></header>
    <flux:button :href="route('crm.cash-sessions.index',['site_id'=>$siteId])" wire:navigate>Danh sách quỹ</flux:button>
    <div class="flex flex-wrap gap-3">
    <flux:button :href="route('crm.shifts.cash-count',$entry['shift_id'])" wire:navigate>Kiểm đếm và chốt quỹ cùng kho</flux:button>
    @if($entry['state']==='OPEN' && app(\App\Modules\Identity\Access::class)->allows(auth()->user(),'cash.remit',$siteId))
    <flux:button :href="route('crm.cash-fund-movements.create',$entry['cash_session_id'])" wire:navigate>Nộp tiền cho quản lý</flux:button>
    @endif
    </div>
    @include('livewire.payments.confirmation')
    @if($canFund && $entry['state']==='OPEN' && !$confirmedInput)
        <form wire:submit="review" class="flex max-w-3xl flex-wrap items-end gap-3"><flux:select wire:model="form.cash_source_id" label="Nguồn cấp thêm chưa sử dụng" required><option value="">Chọn nguồn đã thực nhận</option>@foreach($sources as $source)@if($source['confirmed_amount']!=='0')<option value="{{ $source['cash_source_id'] }}">{{ $source['code'] }} · {{ \App\Support\Display\MoneyFormatter::format($source['confirmed_amount']) }} đ</option>@endif@endforeach</flux:select><flux:button type="submit" variant="primary">Kiểm tra cấp tiền</flux:button><flux:button wire:click="refreshContext">Đọc lại quỹ</flux:button></form>
    @endif
    @if(!$confirmedInput && $canFund && $entry['state']==='OPEN'){{ $sources->links() }}@endif
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-800"><table class="w-full text-left text-sm"><thead><tr><th class="p-3">Lần ghi</th><th class="p-3">Nội dung</th><th class="p-3 text-right">Số tiền (đ)</th><th class="p-3">Ghi nhận</th></tr></thead><tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">@forelse($entry['events'] as $event)<tr><td class="p-3">{{ $event['sequence'] }}</td><td class="p-3">{{ match($event['event_type']) {'OPENING'=>'Tiền đầu ca','CUSTOMER_RECEIPT'=>'Thu tiền khách','FUNDING'=>'Cấp thêm tiền','REFUND_PAYOUT'=>'Hoàn tiền thực chi','MID_SHIFT_REMITTANCE'=>'Thực nộp quản lý',default=>'Ghi quỹ'} }}</td><td class="p-3 text-right font-mono">{{ \App\Support\Display\MoneyFormatter::format($event['signed_amount']) }}</td><td class="p-3">{{ \Carbon\CarbonImmutable::parse($event['posted_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s') }}</td></tr>@empty<tr><td colspan="4" class="p-6">Chưa có phát sinh.</td></tr>@endforelse</tbody></table></div>
    <h2 class="text-lg font-semibold">Nguồn tiền đã sử dụng</h2><ul class="space-y-2 text-sm">@foreach($entry['uses'] as $use)<li>{{ $use['purpose']==='OPENING' ? 'Mở quỹ' : 'Cấp thêm' }} · {{ \App\Support\Display\MoneyFormatter::format($use['amount']) }} đ · <span class="font-mono">{{ $use['cash_source_id'] }}</span></li>@endforeach</ul>
</x-crm.financial-command>
