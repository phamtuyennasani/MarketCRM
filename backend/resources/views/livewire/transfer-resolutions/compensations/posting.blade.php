<div class="min-w-0 w-full space-y-6" dusk="compensation-posting-show">
    <a href="{{ route('crm.transfers.compensations.show', [$transfer['id'], $compensation['id']]) }}" wire:navigate class="crm-document-reference text-sm underline">← {{ $compensation['code'] }}</a>
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">{{ $posting['code'] }}</h1>
        <p class="text-sm">{{ match($posting['stage']) {'COUNT_CORRECTION'=>'Bù phần điều chỉnh kiểm kê sai', 'SUPPLEMENT_DISPATCH'=>'Xuất điều chuyển bổ sung', default=>'Nhận điều chuyển bổ sung'} }} · {{ $posting['qty'] }} kg</p>
        <p class="text-sm text-zinc-500">Xác nhận: {{ $posting['actor']['name'] }} · {{ \Carbon\CarbonImmutable::parse($posting['posted_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i') }}</p></div></header>
    <div class="space-y-4">
        @foreach($posting['movements'] as $movement)
            <article class="crm-section grid gap-3 sm:grid-cols-[1fr_auto]">
                <div><p class="font-medium">{{ $movement['product']['name'] }}</p><p class="mt-1 text-sm">Lô {{ $movement['lot_code'] }} · {{ $movement['location_type'] === 'TRANSIT' ? 'Hàng đang chuyển' : 'Tồn tại điểm bán' }} · {{ $movement['condition'] === 'SELLABLE' ? 'Bán được' : 'Tạm giữ' }}</p></div>
                <p class="font-mono text-lg">{{ $movement['qty_delta'] }} kg</p>
            </article>
        @endforeach
    </div>
    <a href="{{ route('crm.transfers.show', $transfer['id']) }}" class="crm-document-reference text-sm underline" wire:navigate>Mở điều chuyển gốc {{ $transfer['code'] }}</a>
</div>
