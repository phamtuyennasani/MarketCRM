@php($statuses=['DRAFT'=>'Nháp','ACTIVE'=>'Đang vận hành','CLOSING'=>'Đang chốt','CLOSED'=>'Đã đóng','CANCELLED'=>'Đã hủy'])
@php($actions=['activate'=>'Kích hoạt kỳ','cancel'=>'Hủy kỳ nháp','close'=>'Đóng kỳ','skip'=>'Xác nhận điểm nghỉ'])
<div class="min-w-0 w-full space-y-6" dusk="period-show">
    <a href="{{ route('crm.periods.index') }}" wire:navigate class="crm-document-reference text-sm underline underline-offset-4">← Danh sách kỳ</a>
    <header class="crm-page-header"><div class="min-w-0"><p class="mb-2 text-sm text-zinc-500">{{ $entry['code'] }}</p><h1 class="text-2xl font-semibold">{{ $entry['label'] }}</h1><p class="mt-2 text-sm text-zinc-500">{{ $statuses[$entry['status']] }} · {{ $entry['timezone'] }} · Phiên bản {{ $entry['version'] }}</p></div>@if($entry['permissions']['manage'])<div class="flex flex-wrap gap-3">@if($entry['status']==='DRAFT')<flux:button class="crm-wrap-button" variant="primary" wire:click="prepare('activate')" dusk="period-activate">Kích hoạt</flux:button><flux:button class="crm-wrap-button" wire:click="prepare('cancel')">Hủy kỳ nháp</flux:button>@elseif(in_array($entry['status'],['ACTIVE','CLOSING']))<flux:button class="crm-wrap-button" wire:click="prepare('close')" dusk="period-close">Đóng kỳ</flux:button>@endif</div>@endif</header>
    @include('livewire.shifts.messages')
    @if($operation)
        <form wire:submit="confirm" class="crm-section crm-form-width space-y-4" dusk="period-action-form" data-crm-dirty="true"><h2 class="text-lg font-semibold">{{ $actions[$operation] }}</h2>
            <p class="text-sm text-zinc-500">{{ match($operation){'activate'=>'Kỳ đang vận hành trước đó chuyển sang Đang chốt. Ca cũ tiếp tục sử dụng đúng kỳ cũ.','close'=>'Chỉ đóng khi mọi điểm tham gia đã chốt ca hoặc xác nhận nghỉ. Kỳ đã đóng không mở lại.','cancel'=>'Chỉ hủy được kỳ nháp chưa có ca. Mã kỳ và lịch sử vẫn được lưu.',default=>'Xác nhận điểm không mở ca trong kỳ này. Cần ghi lý do để lưu lịch sử.'} }}</p>
            @if($operation==='skip')<flux:textarea wire:model="form.reason" label="Lý do nghỉ" required rows="3" dusk="period-skip-reason"/>@endif
            <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" type="submit" variant="primary" wire:loading.attr="disabled" dusk="period-confirm">Xác nhận</flux:button><flux:button class="crm-wrap-button" type="button" wire:click="cancelForm" wire:confirm="Đóng thao tác? Nếu chưa rõ kết quả, nên thử lại với cùng yêu cầu trước.">Đóng</flux:button></div><p wire:loading wire:target="confirm" role="status" class="text-sm text-zinc-500">Đang xử lý...</p>
        </form>
    @endif
    <div class="grid gap-4 md:grid-cols-2">
        @foreach($entry['participants'] as $site)<section class="crm-section space-y-3" wire:key="participant-{{ $site['site_id'] }}"><h2 class="font-semibold">{{ $site['site_code'] }} · {{ $site['site_name'] }}</h2><p class="text-sm text-zinc-500">{{ $site['is_active'] ? 'Đang hoạt động' : 'Ngừng hoạt động' }} · {{ $site['opening_status']==='READY_TO_OPERATE' ? 'Đã chốt tồn đầu' : 'Chưa hoàn tất tồn đầu' }}</p>
            @if($site['participation_status']==='SKIPPED')<p class="text-sm">Nghỉ trong kỳ · {{ $site['skip_reason'] }}</p>
            @elseif($site['shift'])<p class="text-sm">{{ $site['shift']['status']==='CLOSED' ? 'Ca đã chốt' : ($site['shift']['status']==='COUNTING' ? 'Ca đang kiểm kê' : 'Ca đang mở') }}@if($site['can_view_shift']) · {{ $site['shift']['operating_mode']==='STOCK_ONLY' ? 'Chỉ kho' : 'Kho và tài chính' }}@endif</p>@if($site['can_view_shift'])<a href="{{ route('crm.shifts.show', $site['shift']['id']) }}" wire:navigate class="crm-document-reference text-sm underline underline-offset-4">Xem ca →</a>@endif
            @else<p class="text-sm">{{ $site['participation_status']==='PARTICIPATING' ? 'Tham gia · Chưa mở ca' : 'Chưa vận hành tại lúc tạo kỳ' }}</p>@if($entry['permissions']['manage'] && in_array($entry['status'],['ACTIVE','CLOSING']))<button wire:click="prepare('skip', '{{ $site['site_id'] }}')" class="text-sm underline underline-offset-4">Xác nhận nghỉ</button>@endif
            @endif
        </section>@endforeach
    </div>
    @if($entry['status']==='CLOSING')<p class="text-sm text-zinc-500">Kỳ đang chốt không nhận ca mới. Ca đã mở tiếp tục giữ kỳ này cho mọi giao dịch.</p>@endif
</div>
