<x-crm.financial-command class="min-w-0 w-full space-y-6" dusk="cash-session-show">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Lịch sử quỹ tiền mặt</h1><p class="mt-2">Tiền đầu ca: {{ \App\Support\Display\MoneyFormatter::format($entry['opening_amount']) }} đ · Số dư theo sổ: <strong>{{ \App\Support\Display\MoneyFormatter::format($entry['posted_balance']) }} đ</strong></p></div></header>
    <flux:button class="crm-wrap-button" :href="route('crm.cash-sessions.index',['site_id'=>$siteId])" wire:navigate>Danh sách quỹ</flux:button>
    <div class="flex flex-wrap gap-3">
    <flux:button class="crm-wrap-button" :href="route('crm.shifts.cash-count',$entry['shift_id'])" wire:navigate>Kiểm đếm và chốt quỹ cùng kho</flux:button>
    @if($entry['state']==='OPEN' && app(\App\Modules\Identity\Access::class)->allows(auth()->user(),'cash.remit',$siteId))
    <flux:button class="crm-wrap-button" :href="route('crm.cash-fund-movements.create',$entry['cash_session_id'])" wire:navigate>Nộp tiền cho quản lý</flux:button>
    @endif
    </div>

    @if($canFund && $entry['state']==='OPEN' && !$confirmedInput)
        <form wire:submit="review" class="crm-section crm-form-width flex flex-wrap items-end gap-3"><flux:select wire:model="form.cash_source_id" label="Nguồn cấp thêm chưa sử dụng" required><option value="">Chọn nguồn đã thực nhận</option>@foreach($sources as $source)@if($source['confirmed_amount']!=='0')<option value="{{ $source['cash_source_id'] }}">{{ $source['code'] }} · {{ \App\Support\Display\MoneyFormatter::format($source['confirmed_amount']) }} đ</option>@endif@endforeach</flux:select><flux:button class="crm-wrap-button" type="submit" variant="primary">Kiểm tra cấp tiền</flux:button><flux:button class="crm-wrap-button" wire:click="refreshContext">Đọc lại quỹ</flux:button></form>
    @endif
    @if(!$confirmedInput && $canFund && $entry['state']==='OPEN'){{ $sources->links() }}@endif
    @if(!$result && isset($confirmedInput['cash_source_id']))
        @php($fundingSource = $sources->firstWhere('cash_source_id', $confirmedInput['cash_source_id']))
        <section class="crm-notice space-y-2" data-tone="warning" dusk="cash-funding-review">
            <h2 class="font-semibold">Nguồn cấp thêm đã chọn</h2>
            @if($fundingSource)
                <p class="crm-document-reference">{{ $fundingSource['code'] }}</p>
                <p>Số tiền nguồn: <strong>{{ \App\Support\Display\MoneyFormatter::format($fundingSource['confirmed_amount']) }} đ</strong>.</p>
                <p>Dùng toàn bộ nguồn này một lần để cấp thêm vào quỹ.</p>
            @else
                <p>Nguồn không còn trong danh sách hiện tại. Tra kết quả hoặc quay lại đối chiếu trước khi ghi.</p>
            @endif
        </section>
    @endif
    @include('livewire.payments.confirmation')
    <x-crm.table label="Quỹ tiền mặt và bàn giao"><thead><tr><th>Lần ghi</th><th>Nội dung</th><th class="crm-numeric">Số tiền (đ)</th><th>Ghi nhận</th></tr></thead><tbody>@forelse($entry['events'] as $event)<tr><td>{{ $event['sequence'] }}</td><td>{{ match($event['event_type']) {'OPENING'=>'Tiền đầu ca','CUSTOMER_RECEIPT'=>'Thu tiền khách','FUNDING'=>'Cấp thêm tiền','REFUND_PAYOUT'=>'Hoàn tiền thực chi','MID_SHIFT_REMITTANCE'=>'Thực nộp quản lý',default=>'Ghi quỹ'} }}</td><td class="crm-numeric font-mono">{{ \App\Support\Display\MoneyFormatter::format($event['signed_amount']) }}</td><td>{{ \Carbon\CarbonImmutable::parse($event['posted_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s') }}</td></tr>@empty<tr><td colspan="4">Chưa có phát sinh.</td></tr>@endforelse</tbody></x-crm.table>
    <h2 class="text-lg font-semibold">Nguồn tiền đã sử dụng</h2><ul class="space-y-2 text-sm">@foreach($entry['uses'] as $use)<li>{{ $use['purpose']==='OPENING' ? 'Mở quỹ' : 'Cấp thêm' }} · {{ \App\Support\Display\MoneyFormatter::format($use['amount']) }} đ · <span class="font-mono">{{ $use['cash_source_id'] }}</span></li>@endforeach</ul>
</x-crm.financial-command>
