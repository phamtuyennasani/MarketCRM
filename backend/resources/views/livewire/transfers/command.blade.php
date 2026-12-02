@php($prefix = match($kind) {'DISPATCH'=>'transfer-dispatch','RECEIPT'=>'transfer-receipt','INSPECTION'=>'transfer-inspection',default=>'transit-waste'})
@php($title = match($kind) {'DISPATCH'=>'Xuất chuyển từ điểm gửi','RECEIPT'=>'Kiểm nhận một đợt','INSPECTION'=>'Xác nhận đã kiểm xong cả chuyến',default=>'Ghi hao hụt trong vận chuyển'})
<div class="mx-auto max-w-7xl space-y-6" dusk="{{ $prefix }}-form" data-crm-dirty="true" data-command-source="{{ $this->getId() }}"
    x-data="{ unresolved: false }" x-on:crm-command-resolved.window="if ($event.detail.source === $el.dataset.commandSource) unresolved = false">
    <a href="{{ route('crm.transfers.show',$transferId) }}" wire:navigate wire:confirm="Rời nội dung chưa xác nhận? Nếu chưa rõ kết quả, hãy tra trước." class="text-sm underline underline-offset-4">← {{ $entry['code'] }}</a>
    <header class="border-b border-zinc-200 pb-6 dark:border-zinc-800"><p class="mb-2 text-sm text-zinc-500">{{ $entry['source_site']['name'] }} → {{ $entry['destination_site']['name'] }}</p><h1 class="text-2xl font-semibold">{{ $title }}</h1></header>
    @include('livewire.shifts.messages')
    <div x-show="unresolved || $wire.pending" x-cloak role="status" class="space-y-3 rounded-lg border border-amber-300 p-4"><p class="text-sm">Chưa xác định được kết quả. Nội dung, mã lần cân và mã yêu cầu được giữ nguyên.</p><div class="flex flex-wrap gap-3"><flux:button wire:click="lookupResult" wire:loading.attr="disabled" :dusk="$prefix.'-lookup'">Tra kết quả</flux:button><flux:button wire:click="retry" wire:loading.attr="disabled" :dusk="$prefix.'-retry'">Thử lại cùng nội dung</flux:button></div></div>
    @if(!$canWrite)<p role="alert" class="rounded-lg border border-amber-300 p-4 text-sm">Hiện chưa đủ quyền hoặc điều kiện ghi mới. Vẫn có thể tra hoặc gửi lại yêu cầu đã xác nhận.</p>@endif
    @if(!$siteMatches)<p role="alert" class="rounded-lg border border-amber-300 p-4 text-sm">Chọn đúng điểm {{ $siteId===$entry['source_site_id'] ? $entry['source_site']['name'] : $entry['destination_site']['name'] }} trên thanh làm việc trước khi xác nhận.</p>@endif
    <section class="flex flex-wrap items-center justify-between gap-4 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800"><div><p class="text-sm text-zinc-500">Ca ghi nhận tại đầu đang thao tác</p><p class="mt-1">{{ $context['shift']['period']['label'] ?? 'Chưa có ca đang mở' }} · {{ ($context['shift']['status'] ?? null)==='OPEN' ? 'Đang mở' : 'Chưa thể ghi nhận' }}</p></div><flux:button wire:click="refreshSource" x-bind:disabled="unresolved || $wire.pending || {{ $canWrite ? 'false' : 'true' }}" :dusk="$prefix.'-refresh'">Đọc lại nguồn và ca</flux:button></section>
    @if(!$expectedShiftId)<p role="alert" class="rounded-lg border border-amber-300 p-4 text-sm">Đầu đang ghi sổ chưa có ca OPEN. Nội dung được giữ để tiếp tục sau khi điểm này sẵn sàng.</p>@endif
    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(22rem,0.8fr)]"><form wire:submit="viewPreview" class="space-y-5"><fieldset class="space-y-5" x-bind:disabled="unresolved || $wire.pending || {{ $canWrite ? 'false' : 'true' }}">
        @if($kind==='RECEIPT')
            <p class="rounded-lg border border-zinc-200 p-4 text-sm leading-6 dark:border-zinc-800">Nhập số cân net cho từng lô một lần, rồi tách kg được nhận vào SELLABLE hoặc HOLD. Phần cân chưa xác minh nguồn phải giữ riêng; không nhận vào HOLD để thay cho phần này.</p>
            @foreach($form['lines'] as $index=>$row)
                @php($source = collect($entry['lines'])->firstWhere('transfer_line_id',$row['transfer_line_id']))
                <fieldset wire:key="transfer-receive-line-{{ $row['transfer_line_id'] }}" class="space-y-4 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800"><legend class="px-1 text-sm font-medium">{{ $source['product']['name'] ?? 'Dòng chuyển cần đọc lại' }} · {{ $source['lot']['lot_code'] ?? '' }}</legend><p class="text-sm text-zinc-500">TRANSIT tự do {{ $source['free_qty'] ?? '—' }} kg · đã nhận {{ $source['accepted_qty'] ?? '—' }} kg</p>
                    <flux:input wire:model="form.lines.{{ $index }}.declared_qty" label="Số cân thực tế lần này (kg net)" inputmode="decimal" :dusk="$prefix.'-declared-'.$index"/>
                    <div class="grid gap-4 sm:grid-cols-2"><flux:input wire:model="form.lines.{{ $index }}.sellable_qty" label="Kg nhận vào SELLABLE" inputmode="decimal" :dusk="$prefix.'-sellable-'.$index"/><flux:input wire:model="form.lines.{{ $index }}.hold_qty" label="Kg nhận vào HOLD" inputmode="decimal" :dusk="$prefix.'-hold-'.$index"/></div>
                    <flux:input wire:model="form.lines.{{ $index }}.observed_location" label="Vị trí giữ riêng phần chưa xác minh (nếu có)" :dusk="$prefix.'-location-'.$index"/>
                    <flux:textarea wire:model="form.lines.{{ $index }}.reason" label="Lý do phần chưa xác minh" rows="2" :dusk="$prefix.'-reason-'.$index"/>
                </fieldset>
            @endforeach
            <label class="flex items-start gap-3 text-sm"><input type="checkbox" wire:model="form.inspection_completed" dusk="transfer-receipt-inspection-completed" class="mt-1 rounded border-zinc-300"/><span>Tôi đã kiểm xong toàn bộ chuyến, kể cả các lô không nhận thêm trong lần cân này. Phần còn thiếu cần có mô tả ở ghi chú.</span></label>
            <flux:textarea wire:model="form.notes" label="Ghi chú lần nhận / căn cứ kiểm xong thiếu" rows="3" dusk="transfer-receipt-notes"/>
        @elseif($kind==='WASTE')
            <p class="rounded-lg border border-amber-300 p-4 text-sm leading-6">Chỉ dùng khi đã xác minh hàng mất hoặc hỏng thật trong vận chuyển. Hệ thống giảm TRANSIT, không trừ kho tại điểm lần nữa. Điểm chịu trách nhiệm là điểm đang chọn trên thanh làm việc.</p>
            <label class="block text-sm">Khai báo thiếu cần xử lý<select wire:model="form.discrepancy_id" required dusk="transit-waste-discrepancy" class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="">Chọn phần thiếu có nguồn</option>@foreach($entry['discrepancies'] as $discrepancy)@if($discrepancy['type']==='SHORT' && $discrepancy['status']==='OPEN')<option value="{{ $discrepancy['id'] }}">Thiếu {{ $discrepancy['unresolved_qty'] }} kg · {{ $discrepancy['reason'] }}</option>@endif @endforeach</select></label>
            <flux:input wire:model="form.qty" label="Kg mất/hỏng đã xác minh" inputmode="decimal" required dusk="transit-waste-qty"/>
            <label class="block text-sm">Lý do hao hụt<select wire:model="form.reason_id" required dusk="transit-waste-reason" class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="">Chọn lý do</option>@foreach($reasons as $reason)<option value="{{ $reason['id'] }}">{{ $reason['name'] }}</option>@endforeach</select></label>
            <flux:textarea wire:model="form.notes" label="Căn cứ xác minh và ghi chú trách nhiệm" rows="3" dusk="transit-waste-notes"/>
        @elseif($kind==='INSPECTION')
            <p class="rounded-lg border border-zinc-200 p-4 text-sm leading-6 dark:border-zinc-800">Báo đã kiểm xong toàn bộ chuyến khi không nhận thêm kg. Phần chưa có chứng từ xử lý vẫn ở TRANSIT; thao tác này không tự ghi hao hụt hoặc hoàn hàng về nguồn.</p>
            @foreach($entry['lines'] as $line)<p class="text-sm">{{ $line['product']['name'] }} · {{ $line['lot']['lot_code'] }} · đã nhận {{ $line['accepted_qty'] }} kg · còn TRANSIT {{ $line['transit_qty'] }} kg</p>@endforeach
            <flux:textarea wire:model="form.reason" label="Kết quả kiểm xong và căn cứ phần thiếu" rows="4" required dusk="transfer-inspection-reason"/>
        @else
            <p class="rounded-lg border border-zinc-200 p-4 text-sm leading-6 dark:border-zinc-800">Kiểm đúng các lô đã chuẩn bị để chuyển. Xuất sẽ giảm SELLABLE tại nguồn và tăng TRANSIT của chuyến; điểm nhận chưa tăng tồn.</p>
            @foreach($entry['lines'] as $line)<div class="rounded-lg border border-zinc-200 p-4 text-sm dark:border-zinc-800"><p class="font-medium">{{ $line['product']['name'] }} · {{ $line['lot']['lot_code'] }}</p><p class="mt-2 font-mono">{{ $line['planned_qty'] }} kg net</p></div>@endforeach
        @endif
        <flux:button type="submit" variant="primary" :disabled="!$siteMatches" wire:loading.attr="disabled" :dusk="$prefix.'-preview'">{{ $needsReview ? 'Kiểm tra lại nội dung mới' : 'Kiểm tra trước khi xác nhận' }}</flux:button>
    </fieldset></form>
    <aside class="space-y-4 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800" dusk="{{ $prefix }}-preview-panel"><h2 class="text-lg font-semibold">Kết quả cần xác nhận</h2>
        @if($preview)
            @if($needsReview)<p role="alert" class="text-sm text-amber-700">Nguồn hoặc ca đã thay đổi. Nội dung vẫn được giữ, cần kiểm tra lại trước khi ghi.</p>@endif
            @if($kind==='RECEIPT')
                <dl class="grid grid-cols-2 gap-3 text-sm"><dt>Số cân thực tế</dt><dd class="text-right font-mono" dusk="transfer-receipt-preview-declared">{{ $preview['totals']['total_declared_qty'] }} kg</dd><dt>Được nhận vào sổ</dt><dd class="text-right font-mono" dusk="transfer-receipt-preview-accepted">{{ $preview['totals']['total_accepted_qty'] }} kg</dd><dt>Quan sát chưa xác minh</dt><dd class="text-right font-mono" dusk="transfer-receipt-preview-excess">{{ $preview['totals']['total_excess_qty'] }} kg</dd></dl>
                @foreach($preview['lines'] as $line)<div class="space-y-1 border-t border-zinc-200 pt-3 text-sm dark:border-zinc-800"><p>Cân {{ $line['declared_qty'] }} kg · nhận {{ $line['accepted_qty'] }} kg · còn quan sát {{ $line['excess_qty'] }} kg</p>@foreach($line['allocations'] as $allocation)<p class="text-zinc-500">{{ $allocation['condition']==='SELLABLE' ? 'Bán được' : 'Tạm giữ' }} {{ $allocation['qty'] }} kg</p>@endforeach</div>@endforeach
                @if($form['inspection_completed'])<p class="text-sm text-amber-700">Sẽ ghi biên bản kiểm xong cả chuyến. Phần thiếu còn lại tiếp tục ở TRANSIT chờ xử lý.</p>@endif
                <p class="text-sm text-amber-700">Phần quan sát chưa xác minh không thành tồn SELLABLE hoặc HOLD.</p>
            @elseif($kind==='INSPECTION')
                <p class="text-sm">Xác nhận đã kiểm hết chuyến, lưu khai báo thiếu theo từng dòng và giữ lịch sử các lần cân.</p><p class="font-mono">Còn TRANSIT {{ $preview['totals']['transit_qty'] }} kg</p><p class="whitespace-pre-wrap text-sm">{{ $confirmedInput['reason'] }}</p>
            @else
                <p class="text-sm">{{ $kind==='DISPATCH' ? 'Giảm nguồn, tăng TRANSIT' : 'Giảm TRANSIT do mất/hỏng thật' }}</p><p class="font-mono text-xl" dusk="{{ $prefix }}-preview-total">{{ $preview['totals']['total_qty'] }} kg</p>
            @endif
            @if(!$needsReview)<flux:button variant="primary" wire:click="post" x-on:click="unresolved = true" x-show="!unresolved && !$wire.pending" wire:loading.attr="disabled" :dusk="$prefix.'-confirm'">{{ match($kind) {'DISPATCH'=>'Xác nhận xuất chuyển','RECEIPT'=>'Xác nhận lần nhận','INSPECTION'=>'Xác nhận đã kiểm xong',default=>'Xác nhận hao hụt vận chuyển'} }}</flux:button>@endif
        @else<p class="text-sm leading-6 text-zinc-500">Nhập nội dung rồi kiểm tra. Số cân, lượng ghi sổ và phần còn chờ sẽ hiển thị trước khi xác nhận.</p>@endif
    </aside></div>
</div>
