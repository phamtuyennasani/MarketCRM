<div class="min-w-0 w-full space-y-6" dusk="transfer-discrepancy-show">
    <a href="{{ route('crm.transfer-discrepancies.index') }}" wire:navigate class="crm-document-reference text-sm underline underline-offset-4">← Thiếu và thừa cần đối chiếu</a>
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><p class="text-sm text-zinc-500">{{ $entry['transfer']['source_site']['name'] }} → {{ $entry['transfer']['destination_site']['name'] }}</p><h1 class="mt-2 text-2xl font-semibold">{{ $entry['type']==='SHORT' ? 'Khai báo thiếu' : 'Quan sát thừa chưa xác minh' }}</h1><a class="crm-document-reference mt-3 inline-block underline" href="{{ route('crm.transfers.show',$entry['transfer_id']) }}" wire:navigate>{{ $entry['transfer']['code'] }} · Mở toàn bộ phiếu</a></div></header>
    <dl class="crm-section grid gap-5 sm:grid-cols-3 crm-record-details"><div><dt class="text-sm text-zinc-500">Kg khai ban đầu</dt><dd class="mt-1 font-mono text-xl">{{ $entry['declared_qty'] }}</dd></div><div><dt class="text-sm text-zinc-500">Kg còn xử lý</dt><dd class="mt-1 font-mono text-xl">{{ $entry['unresolved_qty'] }}</dd></div><div><dt class="text-sm text-zinc-500">Trạng thái</dt><dd class="mt-1">{{ $entry['status']==='OPEN' ? 'Còn cần xác minh' : 'Đã có chứng từ xử lý' }}</dd></div></dl>
    <p class="whitespace-pre-wrap text-sm">{{ $entry['reason'] }}</p>
    @if($entry['type']==='EXCESS')<div class="crm-notice text-sm" data-tone="warning"><p>Giữ hàng riêng tại: {{ $entry['observed_location'] }}</p><p class="mt-2">Lượng này chưa thuộc SELLABLE/HOLD hoặc tổng tồn ghi sổ. Khi kiểm kê cần nhận diện và loại trừ đúng lượng quan sát đã chụp tại mốc.</p></div>@else<p class="crm-notice text-sm">Lượng thiếu vẫn ở TRANSIT cho đến khi có nhận bổ sung, nguồn xác nhận nhận trả hoặc chứng từ hao hụt có căn cứ.</p>@endif
    @if($entry['type'] === 'EXCESS' && $entry['status'] === 'OPEN' && collect([$entry['transfer']['source_site']['id'], $entry['transfer']['destination_site']['id']])->contains(fn ($site) => app(\App\Modules\Identity\Access::class)->allows(auth()->user(), 'transfers.view', $site) && app(\App\Modules\Identity\Access::class)->allows(auth()->user(), 'transfers.reconcile', $site)))
        <flux:button :href="route('crm.transfers.compensations.create', $entry['transfer_id'])" wire:navigate variant="primary">Lập hồ sơ đối soát</flux:button>
    @endif
    <section class="space-y-3">
        <h2 class="text-lg font-semibold">Chứng từ đã giải thích lượng lệch</h2>
        @forelse($entry['links'] as $link)
            <div class="crm-section text-sm">
                <p>{{ match($link['type']) {'RECEIVE_ADDITIONAL'=>'Nhận bổ sung', 'TRANSIT_WASTE'=>'Hao hụt vận chuyển', 'RETURN_TO_SOURCE'=>'Nguồn nhận hàng trả', default=>'Nhận bổ sung sau đối soát'} }} · {{ $link['qty'] }} kg</p>
                @if($link['compensation_id'])
                    <a href="{{ route('crm.transfers.compensations.posting', [$entry['transfer_id'], $link['compensation_id'], $link['source_document_id']]) }}" class="crm-document-reference mt-2 inline-block underline" wire:navigate>Mở chứng từ nhận bổ sung</a>
                @elseif($link['resolution_id'])
                    <a href="{{ route('crm.transfers.returns.show', [$entry['transfer_id'], $link['resolution_id']]) }}" class="crm-document-reference mt-2 inline-block underline" wire:navigate>Mở hồ sơ nhận trả về nguồn</a>
                @else
                    <a href="{{ route('crm.transfers.show', $entry['transfer_id']) }}#{{ $link['type'] === 'RECEIVE_ADDITIONAL' ? 'receipt-' : 'transit-waste-' }}{{ $link['source_document_id'] }}" class="crm-document-reference mt-2 inline-block underline" wire:navigate>Mở chứng từ trên phiếu gốc</a>
                @endif
            </div>
        @empty
            <p class="text-sm text-zinc-500">Chưa có chứng từ xử lý. Mở phiếu gốc để thực hiện bước phù hợp với quyền và ca hiện tại.</p>
        @endforelse
    </section>
</div>
