<div class="min-w-0 w-full space-y-6" dusk="cash-count-show">
    <header class="space-y-2"><h1 class="text-2xl font-semibold">Kiểm đếm quỹ {{ $entry['code'] }}</h1><p>{{ $entry['status'] }} · Mốc kho/quỹ {{ $entry['cutoff_at'] }}</p></header>
    <dl class="grid gap-4 rounded-lg border p-4 sm:grid-cols-3"><div><dt>Dự kiến tại mốc</dt><dd dusk="cash-count-expected">{{ $entry['expected_amount'] }} đ</dd></div><div><dt>Thực đếm</dt><dd dusk="cash-count-actual">{{ $entry['counted_amount'] ?? 'Chưa nhập' }} đ</dd></div><div><dt>Chênh lệch</dt><dd dusk="cash-count-difference">{{ $entry['difference_amount'] ?? 'Chưa tính' }} đ</dd></div><div><dt>Người đếm</dt><dd>@include('livewire.cash.actor',['id'=>$entry['counted_by']])</dd></div><div><dt>Người duyệt</dt><dd dusk="cash-count-approver">@include('livewire.cash.actor',['id'=>$entry['approved_by']])</dd></div><div><dt>Người chốt</dt><dd>@include('livewire.cash.actor',['id'=>$entry['posted_by']])</dd></div></dl>
    <section class="space-y-2 rounded-lg border p-4" dusk="cash-count-source-totals"><h2 class="font-semibold">Các thành phần đã khóa tại mốc kiểm kê</h2>
    @foreach(['opening_amount'=>'Quỹ đầu ca','retained_receipts_amount'=>'Tiền thu đang giữ','funding_amount'=>'Nguồn bổ sung đã nhận','actual_payout_amount'=>'Hoàn tiền đã thực chi','actual_remittance_amount'=>'Tiền đã thực nộp','applied_same_origin_correction_delta'=>'Điều chỉnh đã ghi vào quỹ gốc'] as $key=>$label)
    <p>{{ $label }}: {{ $entry['source_totals'][$key] }} đ</p>
    @endforeach
    </section>
    <p>{{ $entry['reason'] ?? '' }}</p><p class="text-sm text-zinc-500">Chênh lệch được lưu trong biên bản; không tự tạo dòng thu/chi hoặc điều chỉnh số dư sổ.</p>
    @if($entry['denominations'])
    <section class="space-y-2"><h2 class="font-semibold">Bảng mệnh giá đã ghi nhận</h2>
    @foreach($entry['denominations'] as $row)
    <p>{{ $row['denomination'] }} đ × {{ $row['pieces'] }} tờ</p>
    @endforeach
    </section>
    @endif
    <div class="flex flex-wrap gap-3"><flux:button :href="route('crm.stock-counts.show',$entry['stock_count_id'])" wire:navigate>Kiểm kê kho cùng mốc</flux:button>
    @foreach(['save'=>'Nhập thực đếm','submit'=>'Gửi duyệt','approve'=>'Duyệt thực đếm','return'=>'Trả lại để sửa'] as $verb=>$label)
        @if($entry['permissions'][$verb])
        <flux:button :href="route('crm.cash-counts.form',[$entry['id'],$verb])" wire:navigate>{{ $label }}</flux:button>
        @endif
    @endforeach
    @if($canClose)
    <flux:button :href="route('crm.cash-counts.form',[$entry['id'],'close'])" wire:navigate variant="primary" dusk="cash-count-close">Chốt kho và quỹ</flux:button>
    @endif
    @if($entry['permissions']['create_handover'])
    <flux:button :href="route('crm.cash-handovers.create',$entry['id'])" wire:navigate variant="primary">Lập bàn giao từ số thực đếm</flux:button>
    @endif
    </div>
</div>
