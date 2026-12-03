<div class="min-w-0 w-full space-y-6" dusk="transfer-return-show">
    @php($productLine = collect($transfer['lines'])->firstWhere('transfer_line_id', $resolution['transfer_line_id']))
    <a href="{{ route('crm.transfers.show', $transfer['id']) }}" wire:navigate class="text-sm underline">← {{ $transfer['code'] }}</a>
    <header class="flex flex-wrap justify-between gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-800">
        <div><p class="text-sm text-zinc-500">{{ $transfer['destination_site']['name'] }} → {{ $transfer['source_site']['name'] }}</p><h1 class="mt-2 text-2xl font-semibold">Trả nguồn · {{ $resolution['code'] }}</h1><p class="mt-2 text-sm" dusk="return-status">{{ match($resolution['status']) {'PENDING_RECEIPT'=>'Chờ nguồn nhận', 'PARTIALLY_RECEIVED'=>'Nguồn đã nhận một phần', 'RECEIVED'=>'Nguồn đã nhận đủ', 'CANCELLED'=>'Đã hủy phần chờ', default=>'Đã đóng phần chưa nhận'} }}</p></div>
        <div class="flex flex-wrap gap-3">
            @if($resolution['permissions']['receive'] && session('crm.site_id') === $transfer['source_site_id'])<flux:button :href="route('crm.transfers.returns.receive', [$transfer['id'], $resolution['id']])" wire:navigate variant="primary" dusk="return-receive">Nguồn nhận một đợt</flux:button>@endif
            @if($resolution['permissions']['confirm'] && session('crm.site_id') === $transfer['source_site_id'])<flux:button :href="route('crm.transfers.returns.confirm', [$transfer['id'], $resolution['id']])" wire:navigate dusk="return-confirm-remainder">Xác minh chưa nhận</flux:button>@endif
            @if($resolution['permissions']['close'] && session('crm.site_id') === $transfer['destination_site_id'])<flux:button :href="route('crm.transfers.returns.close', [$transfer['id'], $resolution['id']])" wire:navigate dusk="return-close-remainder">Đóng phần chờ nhận</flux:button>@endif
        </div>
    </header>
    @if($productLine)
        <p class="text-sm" dusk="return-product-lot">{{ $productLine['product']['name'] }} · Lô <span class="font-mono">{{ $productLine['lot']['lot_code'] }}</span></p>
    @endif
    <dl class="grid grid-cols-2 gap-5 rounded-lg border border-zinc-200 p-5 sm:grid-cols-4 dark:border-zinc-800">
        @foreach(['qty'=>'Gửi trả', 'received_qty'=>'Nguồn đã nhận', 'reserved_qty'=>'Còn dành cho phiếu', 'released_qty'=>'Đã giải phóng về TRANSIT'] as $field=>$label)<div><dt class="text-sm text-zinc-500">{{ $label }}</dt><dd class="mt-2 font-mono text-lg" dusk="return-{{ $field }}">{{ $resolution[$field] }} kg</dd></div>@endforeach
    </dl>
    <div class="grid gap-5 md:grid-cols-2">
        <section class="space-y-3 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800"><h2 class="font-semibold">Chứng từ gốc</h2><p class="text-sm">Người giao: {{ $resolution['handed_over_by'] }}</p><p class="whitespace-pre-wrap text-sm">{{ $resolution['reason'] }}</p><a class="block text-sm underline" href="{{ route('crm.transfer-discrepancies.show', $resolution['discrepancy_id']) }}" wire:navigate>Chênh lệch gốc</a><p class="text-sm text-zinc-500">@if(app(\App\Modules\Identity\Access::class)->allows(auth()->user(), 'shifts.view', $resolution['site_id']))<a href="{{ route('crm.shifts.show', $resolution['shift_id']) }}" class="underline" wire:navigate>Mở ca lập phiếu</a>@else
Lập tại điểm đích của chuyến
@endif</p></section>
        <section class="space-y-3 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800"><h2 class="font-semibold">Đối chiếu kho</h2><p class="text-sm">Lập phiếu trả chỉ dành lượng tại TRANSIT. Tồn nguồn tăng theo từng lần nguồn thực nhận, giữ nguyên mã lô và FIFO.</p><p class="text-sm">Toàn chuyến còn TRANSIT: <span class="font-mono">{{ $transfer['totals']['transit_qty'] }} kg</span></p><p class="text-sm">Chênh lệch và lượng quan sát còn mở được theo dõi trên phiếu điều chuyển gốc.</p></section>
    </div>
    <section class="space-y-4"><h2 class="text-lg font-semibold">Các lần cân nhận tại nguồn</h2>
        @forelse($resolution['receipts'] as $receipt)<article class="space-y-2 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800"><div class="flex flex-wrap justify-between gap-3"><h3 class="font-medium">{{ $receipt['code'] }}</h3><p class="font-mono">{{ $receipt['qty'] }} kg · {{ $receipt['condition'] === 'SELLABLE' ? 'Bán được' : 'Tạm giữ' }}</p></div><p class="text-sm text-zinc-500">{{ \Carbon\CarbonImmutable::parse($receipt['posted_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i') }}</p><p class="text-sm">{{ $receipt['notes'] }}</p>@if($receipt['stock_event_id'])@if(app(\App\Modules\Identity\Access::class)->allows(auth()->user(), 'shifts.view', $receipt['site_id']))<a href="{{ route('crm.shifts.show', $receipt['shift_id']) }}" class="text-sm underline" wire:navigate>Mở ca nhận hàng</a>@endif@endif</article>
        @empty<p class="text-sm text-zinc-500">Nguồn chưa xác nhận lần cân nào.</p>@endforelse
    </section>
    <section class="space-y-4"><h2 class="text-lg font-semibold">Xác minh phần chưa nhận</h2>
        @forelse($resolution['confirmations'] as $confirmation)<article class="space-y-2 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800"><p class="text-sm">{{ \Carbon\CarbonImmutable::parse($confirmation['confirmed_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i') }} · {{ ($resolution['closure']['confirmation_id'] ?? null) === $confirmation['id'] ? 'Đã dùng để đóng phần chờ' : ($confirmation['current'] ? 'Căn cứ hiện tại' : 'Căn cứ đã thay đổi — cần xác minh lại trước khi đóng') }}</p><p class="text-sm">Chưa nhận: <span class="font-mono">{{ $confirmation['reserved_qty'] }} kg</span></p><p class="whitespace-pre-wrap text-sm">{{ $confirmation['proof_note'] }}</p></article>
        @empty<p class="text-sm text-zinc-500">Chưa có xác nhận của điểm nguồn.</p>@endforelse
        @if($resolution['closure'])<article class="space-y-2 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800" dusk="return-closure"><h3 class="font-medium">Chứng từ đóng phần dư</h3><p class="font-mono text-sm">{{ $resolution['closure']['id'] }}</p><p class="text-sm">Giải phóng {{ $resolution['closure']['qty'] }} kg, tiếp tục ở TRANSIT.</p><p class="whitespace-pre-wrap text-sm">{{ $resolution['closure']['reason'] }}</p></article>@endif
    </section>
</div>
