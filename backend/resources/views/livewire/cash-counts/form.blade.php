<x-crm.financial-command dusk="cash-count-form">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">{{ match($decision) {'save'=>'Nhập kiểm đếm quỹ','submit'=>'Gửi kiểm đếm quỹ','approve'=>'Duyệt kiểm đếm quỹ','return'=>'Trả lại kiểm đếm',default=>'Chốt kho và quỹ'} }}</h1><p>{{ $entry['code'] }} · Mốc kho và quỹ {{ \App\Livewire\Reports\Payments\ReportDisplay::time($entry['cutoff_at']) }}</p><a class="crm-document-reference underline" href="{{ route('crm.cash-counts.show',$countId) }}" wire:navigate>Xem kiểm đếm và căn cứ</a></div></header>
    <dl class="grid gap-4 sm:grid-cols-3"><div><dt>Quỹ dự kiến tại mốc</dt><dd>{{ \App\Support\Display\MoneyFormatter::format($entry['expected_amount']) }} đ</dd></div><div><dt>Đã nhập thực đếm</dt><dd>{{ $entry['counted_amount']===null?'Chưa nhập':\App\Support\Display\MoneyFormatter::format($entry['counted_amount']).' đ' }}</dd></div><div><dt>Chênh lệch</dt><dd>{{ $entry['difference_amount']===null?'Chưa tính':$entry['difference_amount'].' đ' }}</dd></div></dl>

    @if(!$result)
    <div class="crm-section crm-form-width space-y-4">
        @if($decision==='save')
        <flux:input wire:model.live="form.counted_amount" inputmode="numeric" label="Số tiền thực đếm (đ)" dusk="cash-count-counted"/>
        <flux:textarea wire:model.live="form.reason" label="Lý do và căn cứ chênh lệch (bắt buộc khi khác số dự kiến)" dusk="cash-count-reason"/>
        <section class="space-y-3"><h2 class="font-medium">Bảng mệnh giá (tùy chọn)</h2><p class="text-sm text-zinc-500">Nếu nhập bảng mệnh giá, tổng phải đúng số thực đếm.</p>
        @foreach($form['denominations'] as $i=>$row)
        <div class="flex flex-wrap gap-3" wire:key="denomination-{{ $i }}"><flux:input wire:model.live="form.denominations.{{ $i }}.denomination" label="Mệnh giá (đ)" inputmode="numeric"/><flux:input wire:model.live="form.denominations.{{ $i }}.pieces" label="Số tờ" inputmode="numeric"/><flux:button class="crm-wrap-button" wire:click="removeDenomination({{ $i }})">Bỏ dòng</flux:button></div>
        @endforeach
        <flux:button class="crm-wrap-button" wire:click="addDenomination">Thêm mệnh giá</flux:button></section>
        @elseif($decision==='return')
        <flux:textarea wire:model.live="form.reason" label="Lý do trả lại để đếm/sửa"/>
        @elseif($decision==='close')
        <p class="crm-notice" data-tone="warning">Cả kiểm kê kho và kiểm đếm quỹ phải được duyệt đúng phiên bản. Chênh tiền được ghi trong biên bản, không tự tạo thu/chi hoặc thay số dư sổ.</p>
        @endif
        <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" wire:click="refreshSource">Đọc lại phiên bản để đối chiếu</flux:button><flux:button class="crm-wrap-button" wire:click="review" variant="primary" dusk="cash-count-review">Đối chiếu trước khi xác nhận</flux:button></div>
    </div>
    @endif
    @if($preview)
    <section class="crm-notice space-y-2" dusk="cash-count-preview" data-tone="warning"><h2 class="font-semibold">Nội dung đang xác nhận</h2><p>Quỹ dự kiến {{ \App\Support\Display\MoneyFormatter::currency($preview['expected_amount']) }} · Thực đếm {{ $preview['counted_amount'] ?? 'chưa nhập' }} đ</p><p>{{ $preview['reason'] ?? '' }}</p></section>
    @endif
    @include('livewire.cash.command-confirmation',['confirmationTitle'=>'Đối chiếu trước khi ghi nhận','confirmationLabel'=>$decision==='close'?'Chốt kho và quỹ cùng mốc':'Xác nhận thao tác kiểm đếm'])
</x-crm.financial-command>
