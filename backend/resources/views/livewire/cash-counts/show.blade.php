<div class="min-w-0 w-full space-y-6" dusk="cash-count-show">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Kiểm đếm quỹ {{ $entry['code'] }}</h1><p>{{ $entry['status'] === 'CANCELLED' ? 'Đã hủy kiểm đếm' : \App\Livewire\Reports\Payments\ReportDisplay::label($entry['status']) }} · Mốc kho/quỹ {{ \App\Livewire\Reports\Payments\ReportDisplay::time($entry['cutoff_at']) }}</p></div></header>
    <dl class="crm-section crm-data-summary grid gap-4 sm:grid-cols-3 crm-record-details"><div><dt>Dự kiến tại mốc</dt><dd dusk="cash-count-expected">{{ \App\Support\Display\MoneyFormatter::currency($entry['expected_amount']) }}</dd></div><div><dt>Thực đếm</dt><dd dusk="cash-count-actual">{{ \App\Support\Display\MoneyFormatter::currency($entry['counted_amount'] ?? null, 'Chưa nhập') }}</dd></div><div><dt>Chênh lệch</dt><dd dusk="cash-count-difference">{{ \App\Support\Display\MoneyFormatter::currency($entry['difference_amount'] ?? null, 'Chưa tính') }}</dd></div><div><dt>Người đếm</dt><dd>@include('livewire.cash.actor',['id'=>$entry['counted_by']])</dd></div><div><dt>Người duyệt</dt><dd dusk="cash-count-approver">@include('livewire.cash.actor',['id'=>$entry['approved_by']])</dd></div><div><dt>Người chốt</dt><dd>@include('livewire.cash.actor',['id'=>$entry['posted_by']])</dd></div></dl>
    <section class="crm-section space-y-2" dusk="cash-count-source-totals"><h2 class="font-semibold">Các thành phần đã khóa tại mốc kiểm kê</h2>
    @foreach(['opening_amount'=>'Quỹ đầu ca','retained_receipts_amount'=>'Tiền thu đang giữ','funding_amount'=>'Nguồn bổ sung đã nhận','actual_payout_amount'=>'Hoàn tiền đã thực chi','actual_remittance_amount'=>'Tiền đã thực nộp','applied_same_origin_correction_delta'=>'Điều chỉnh đã ghi vào quỹ gốc'] as $key=>$label)
    <p>{{ $label }}: {{ \App\Support\Display\MoneyFormatter::currency($entry['source_totals'][$key]) }}</p>
    @endforeach
    </section>
    <p>{{ $entry['reason'] ?? '' }}</p><p class="text-sm text-zinc-500">Chênh lệch được lưu trong biên bản; không tự tạo dòng thu/chi hoặc điều chỉnh số dư sổ.</p>
    @if($entry['denominations'])
    <section class="space-y-2"><h2 class="font-semibold">Bảng mệnh giá đã ghi nhận</h2>
    @foreach($entry['denominations'] as $row)
    <p>{{ \App\Support\Display\MoneyFormatter::currency($row['denomination']) }} × {{ $row['pieces'] }} tờ</p>
    @endforeach
    </section>
    @endif
    <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" :href="route('crm.stock-counts.show',$entry['stock_count_id'])" wire:navigate>Kiểm kê kho cùng mốc</flux:button>
    @foreach(['save'=>'Nhập thực đếm','submit'=>'Gửi duyệt','approve'=>'Duyệt thực đếm','return'=>'Trả lại để sửa'] as $verb=>$label)
        @if($entry['permissions'][$verb])
        <flux:button class="crm-wrap-button" :href="route('crm.cash-counts.form',[$entry['id'],$verb])" wire:navigate>{{ $label }}</flux:button>
        @endif
    @endforeach
    @if($canClose)
    <flux:button class="crm-wrap-button" :href="route('crm.cash-counts.form',[$entry['id'],'close'])" wire:navigate variant="primary" dusk="cash-count-close">Chốt kho và quỹ</flux:button>
    @endif
    @if($entry['permissions']['create_handover'])
    <flux:button class="crm-wrap-button" :href="route('crm.cash-handovers.create',$entry['id'])" wire:navigate variant="primary">Lập bàn giao từ số thực đếm</flux:button>
    @endif
    </div>
</div>
