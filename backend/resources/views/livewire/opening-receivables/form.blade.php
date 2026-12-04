<x-crm.financial-command class="min-w-0 w-full space-y-6" dusk="opening-receivable-form">
    @if($siteId === '')
        <h1 class="text-2xl font-semibold">Nợ đầu</h1>
        <x-crm.command-site-picker :sites="$creationSites" />
    @else
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Nợ đầu · {{ $entry['code'] }} · {{ $entry['name'] }}</h1><p class="mt-2 text-sm text-zinc-500">{{ $site->code }} · {{ $site->name }}. Chỉ nhập số đã đối chiếu với sổ cũ tại sạp này, kể cả khi nợ bằng 0.</p></div></header>
    <flux:button class="crm-wrap-button" :href="route('crm.opening-receivables.index',['site_id'=>$siteId])" wire:navigate>Danh sách công nợ</flux:button>
    @include('livewire.payments.confirmation')
    @if($entry['opening'])
        <dl class="crm-section crm-record-details grid gap-3 sm:grid-cols-2"><div><dt class="text-sm text-zinc-500">Mã chứng từ</dt><dd>{{ $entry['opening']['code'] }}</dd></div><div><dt class="text-sm text-zinc-500">Nợ đầu đã xác nhận</dt><dd class="font-mono">{{ \App\Support\Display\MoneyFormatter::format($entry['opening']['opening_amount']) }} đ</dd></div><div><dt class="text-sm text-zinc-500">Mốc sổ cũ (giờ địa phương)</dt><dd>{{ \Carbon\CarbonImmutable::parse($entry['opening']['cutoff_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s') }}</dd></div><div><dt class="text-sm text-zinc-500">Căn cứ</dt><dd>{{ $entry['opening']['source_note'] }}</dd></div></dl>
    @elseif($entry['initialization_status']==='READY')
        <p>Khách đã được khởi tạo theo chứng cứ tạo mới. Số dư hiện tại: {{ \App\Support\Display\MoneyFormatter::format($entry['balance']) }} đ.</p>
    @elseif(!$canPost)
        <p role="status">Chưa đủ điều kiện ghi nợ đầu. Cần đợt chuyển sổ đã khóa và quyền khởi tạo công nợ tại điểm.</p>
    @elseif(!$confirmedInput)
        <p class="text-sm">Mốc đối chiếu: {{ \Carbon\CarbonImmutable::parse($context['batch']['cutoff_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s') }}. Đợt {{ $context['batch']['id'] }}.</p>
        <form wire:submit="review" class="crm-section crm-form-width space-y-4"><flux:input wire:model="form.code" label="Mã phiếu nợ đầu" required maxlength="64"/><x-crm.money-input wire:model="form.opening_amount" label="Nợ đầu đã đối chiếu (đ)" inputmode="numeric" placeholder="Nhập 0 nếu đã xác nhận không nợ" required/><flux:textarea wire:model="form.source_note" label="Căn cứ từ sổ cũ" required maxlength="1000"/><div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" type="submit" variant="primary">Kiểm tra nội dung</flux:button><flux:button class="crm-wrap-button" wire:click="refreshContext">Đọc lại mốc chuyển sổ</flux:button></div></form>
    @endif
    @endif
</x-crm.financial-command>
