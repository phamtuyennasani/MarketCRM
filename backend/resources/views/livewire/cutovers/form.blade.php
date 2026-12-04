<x-crm.financial-command dusk="cutover-form">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><p class="text-sm text-zinc-500">Chuyển sổ tài chính</p><h1 class="text-2xl font-semibold">{{ ['prepare'=>'Chuẩn bị chuyển sổ','freeze'=>'Xác nhận khóa sổ kho cũ','activate'=>'Kích hoạt sổ tài chính'][$decision] }}</h1></div></header>
    @if($site)<p class="crm-document-reference">{{ $site->code }} · {{ $site->name }}</p>@endif

    @if($siteId === '')
        <x-crm.command-site-picker :sites="$creationSites" />
    @elseif($result)
        <a href="{{ route('crm.cutovers.show',$result['document_id']) }}" wire:navigate class="crm-document-reference font-medium underline" dusk="cutover-result-link">Xem trạng thái và bước tiếp theo</a>
    @elseif(!$confirmedInput)
        <form wire:submit="review" class="crm-section crm-form-width space-y-4">
        @if($decision==='prepare')
            <flux:input wire:model="form.code" label="Mã đợt chuyển sổ" required dusk="cutover-code" />
            <flux:input type="datetime-local" step="any" wire:model="form.proposed_cutoff_at" label="Mốc dự kiến (giờ Việt Nam, có thể để trống)" dusk="cutover-proposed-cutoff" />
            <flux:textarea wire:model="form.source_note" label="Căn cứ và kế hoạch đối chiếu" required dusk="cutover-source-note" />
            <p>Chuẩn bị giữ kho cũ hoạt động. Mốc dự kiến không thay thế mốc khóa thực tế do máy chủ ghi.</p>
        @else
            <p>Đợt {{ $context['code'] }} · phiên đợt {{ $context['version'] }} · phiên cấu hình {{ $context['setting']['version'] ?? 0 }}</p>
            @if($decision==='freeze')
                <p>Khóa theo biên bản {{ $context['freeze_candidate']['period_label'] ?? 'chưa có' }} · {{ \App\Livewire\Reports\Payments\ReportDisplay::time($context['freeze_candidate']['closed_at'] ?? null) }}.</p><p class="crm-notice" data-tone="warning">Sau khóa, điểm không được mở thêm ca kho cũ. Mốc khóa thực tế là giờ máy chủ khi lệnh thành công; nợ đầu phải dựa trên căn cứ đã khóa.</p>
            @else
                <label class="block text-sm">Kỳ bắt đầu dùng sổ tiền<select wire:model="form.effective_business_period_id" required class="mt-1 block w-full rounded-md border bg-transparent px-3 py-2" dusk="cutover-effective-period"><option value="">Chọn kỳ đang hoạt động</option>@foreach($context['activation_periods'] as $period)<option value="{{ $period['id'] }}">{{ $period['label'] }}</option>@endforeach</select></label><p>Kỳ phải sau kỳ kho cũ, chưa mở ca hoặc xác nhận nghỉ tại điểm. Kích hoạt không tự tạo nợ đầu cho khách chưa xác nhận và không tự bật cấu hình môi trường.</p>
            @endif
            <flux:button class="crm-wrap-button" wire:click="refreshContext" type="button">Đọc lại phiên và căn cứ</flux:button>
        @endif
        <flux:button class="crm-wrap-button" type="submit" variant="primary" dusk="cutover-review">Kiểm tra trước khi xác nhận</flux:button></form>
    @endif
    @if($confirmedInput && $decision!=='prepare')
        <section class="crm-section space-y-2" dusk="cutover-reviewed-basis"><p>Đợt {{ $context['code'] }} · phiên {{ $confirmedInput['expected_batch_version'] }} · cấu hình {{ $confirmedInput['expected_setting_version'] }}</p><p class="break-all text-xs">Căn cứ đã chọn: {{ $confirmedInput['expected_basis_fingerprint'] }}</p>
        @if($decision==='freeze')
            <p>Ca kho cũ: {{ $context['freeze_candidate']['period_label'] }}. Sau khi thành công, không mở lại sổ kho cũ.</p>
        @else
            <p>Kỳ kích hoạt: {{ collect($context['activation_periods'])->firstWhere('id',$confirmedInput['effective_business_period_id'])['label'] ?? 'Kỳ đã chọn' }}. Khách chưa đối chiếu vẫn bị chặn giao dịch.</p>
        @endif
        </section>
    @endif
    @include('livewire.payments.confirmation')
</x-crm.financial-command>
