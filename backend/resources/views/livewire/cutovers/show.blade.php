<div class="min-w-0 w-full space-y-6" dusk="cutover-show">
    <a href="{{ route('crm.cutovers.index',['site_id'=>$entry['site_id']]) }}" wire:navigate class="text-sm underline">← Các đợt chuyển sổ</a>
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Chuyển sổ {{ $entry['code'] }}</h1><p dusk="cutover-state">{{ ['PREPARING'=>'Đang chuẩn bị','LEGACY_FROZEN'=>'Đã khóa sổ kho cũ','ACTIVE'=>'Đã kích hoạt','CANCELLED'=>'Đã hủy'][$entry['state']] }} · phiên đợt {{ $entry['version'] }} · phiên cấu hình {{ $entry['setting']['version'] ?? 0 }}</p></div></header>
    <dl class="crm-section grid gap-4 sm:grid-cols-2 crm-record-details"><div><dt class="text-sm text-zinc-500">Mốc dự kiến, chỉ để đối chiếu</dt><dd class="break-all">{{ isset($entry['proposed_cutoff_at']) ? \App\Livewire\Reports\Payments\ReportDisplay::time($entry['proposed_cutoff_at']) : 'Chưa đề xuất' }}</dd></div><div><dt class="text-sm text-zinc-500">Mốc khóa thực tế do máy chủ ghi</dt><dd class="break-all" dusk="cutover-final-cutoff">{{ isset($entry['final_cutoff_at']) ? \App\Livewire\Reports\Payments\ReportDisplay::time($entry['final_cutoff_at']) : 'Chưa khóa' }}</dd></div><div><dt class="text-sm text-zinc-500">Người chuẩn bị</dt><dd>{{ $actors[$entry['created_by']] ?? $entry['created_by'] }}</dd></div><div><dt class="text-sm text-zinc-500">Người khóa / kích hoạt</dt><dd>{{ $actors[$entry['frozen_by'] ?? ''] ?? $entry['frozen_by'] ?? 'Chưa khóa' }} / {{ $actors[$entry['activated_by'] ?? ''] ?? $entry['activated_by'] ?? 'Chưa kích hoạt' }}</dd></div><div class="sm:col-span-2"><dt class="text-sm text-zinc-500">Căn cứ chuyển sổ</dt><dd class="whitespace-pre-wrap">{{ $entry['source_note'] }}</dd></div></dl>
    @if($entry['legacy_basis'])
        <section class="crm-section space-y-2"><h2 class="font-semibold">Biên bản kho cũ đã khóa</h2><p>{{ $entry['legacy_basis']['period_label'] }} · {{ \App\Livewire\Reports\Payments\ReportDisplay::time($entry['legacy_basis']['closed_at']) }}</p><p class="break-all text-xs">Phiên căn cứ {{ $entry['legacy_basis_fingerprint'] }}</p>
        @if($entry['permissions']['view_legacy_shift'])
            <a href="{{ route('crm.shifts.close-report',$entry['legacy_basis']['shift_id']) }}" class="crm-document-reference underline" wire:navigate>Xem biên bản chốt kho</a>
        @endif
        </section>
    @endif
    @if($entry['state']==='PREPARING')
        <section class="crm-section space-y-3"><h2 class="font-semibold">Khóa sổ kho cũ</h2><p>Trong lúc chuẩn bị, kho cũ còn được vận hành. Phải chốt hết ca kho cũ trước khi khóa; sau khóa không mở lại ca kho cũ.</p>
        @if($entry['has_open_legacy_shift'])
            <p role="status">Còn ca kho đang mở hoặc kiểm kê. Hoàn tất chốt ca trước.</p>
        @elseif($entry['freeze_candidate'])
            <p>Căn cứ mới nhất: {{ $entry['freeze_candidate']['period_label'] }} · {{ \App\Livewire\Reports\Payments\ReportDisplay::time($entry['freeze_candidate']['closed_at']) }}</p><flux:button class="crm-wrap-button" :href="route('crm.cutovers.form',[$entry['id'],'freeze'])" wire:navigate dusk="cutover-freeze-link">Đối chiếu và khóa sổ cũ</flux:button>
        @else
            <p>Cần biên bản chốt ca kho cũ thực tế trước khi khóa.</p>
        @endif
        </section>
    @endif
    @if(in_array($entry['state'],['LEGACY_FROZEN','ACTIVE'],true))
        <section class="crm-section space-y-3"><h2 class="font-semibold">Nợ đầu từng khách</h2><p>Khách chưa xác nhận vẫn chưa khởi tạo và bị chặn giao dịch. Xác nhận 0 là một biên bản riêng; kích hoạt không tự xác nhận toàn bộ khách. Đơn cũ thiếu căn cứ vẫn chưa xác định, không đổi thành đã thanh toán.</p>
        @if(isset($entry['accounts']))
            <p dusk="cutover-account-progress">Đã đối chiếu {{ $entry['accounts']['ready_count'] }} · chưa khởi tạo {{ $entry['accounts']['not_initialized_count'] }}</p><flux:button class="crm-wrap-button" :href="route('crm.opening-receivables.index',['site_id'=>$entry['site_id']])" wire:navigate dusk="cutover-opening-link">Đối chiếu nợ đầu</flux:button>
        @else
            <p>Danh sách và số liệu khách cần quyền xem khách hàng và thanh toán.</p>
        @endif
        </section>
    @endif
    @if($entry['state']==='LEGACY_FROZEN')
        <flux:button class="crm-wrap-button" :href="route('crm.cutovers.form',[$entry['id'],'activate'])" variant="primary" wire:navigate dusk="cutover-activate-link">Đối chiếu và kích hoạt</flux:button>
    @elseif($entry['state']==='ACTIVE')
        <p dusk="cutover-active">Đã kích hoạt sổ tại điểm. Cấu hình cho phép ghi tiền của môi trường hiện {{ $entry['runtime_enabled'] ? 'đang bật' : 'đang tắt' }}; yêu cầu không thể tự bật cấu hình này.</p><flux:button class="crm-wrap-button" :href="route('crm.shifts.index')" wire:navigate dusk="cutover-open-shift-link">Xem danh sách ca</flux:button><p class="text-sm text-zinc-500">Mở ca trên ứng dụng Flutter.</p>
    @endif
</div>
