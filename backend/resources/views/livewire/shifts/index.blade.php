@php($statuses=['OPEN'=>'Đang mở','COUNTING'=>'Đang kiểm kê','CLOSED'=>'Đã chốt'])
<x-crm.financial-command class="min-w-0 w-full space-y-6" dusk="shifts-index">
    <header class="flex flex-wrap items-start justify-between gap-4 border-b border-zinc-200 pb-6 dark:border-zinc-800"><div><p class="mb-2 text-sm text-zinc-500">Vận hành tại điểm</p><h1 class="text-2xl font-semibold">Ca làm việc</h1><p class="mt-2 text-sm text-zinc-500">Mỗi điểm chỉ có một ca đang mở hoặc kiểm kê. Ca giữ nguyên kỳ kể cả qua nửa đêm.</p></div>@if($sites->isNotEmpty())<flux:button variant="primary" wire:click="openForm" dusk="shift-open">Mở ca</flux:button>@endif</header>
    @include('livewire.shifts.messages')
    @include('livewire.payments.confirmation')
    @if($confirmedInput && isset($confirmedInput['opening']))
        <section class="space-y-2 rounded-lg border p-4" dusk="shift-opening-review"><h2 class="font-semibold">Tiền đầu ca đã đối chiếu</h2><p dusk="shift-opening-reviewed-amount">{{ \App\Support\Display\MoneyFormatter::format($confirmedInput['opening']['opening_amount']) }} đ</p>
        @if($confirmedInput['opening']['opening_amount']==='0')
            <p>Xác nhận đã kiểm đếm tiền đầu ca bằng 0. Máy chủ tạo biên bản đếm 0 mới cho đúng ca này.</p>
        @else
            <ul class="space-y-1">@foreach($confirmedInput['opening']['cash_source_ids'] as $sourceId)<li>{{ collect($openingContext['source_options'])->firstWhere('id',$sourceId)['code'] ?? $sourceId }} · dùng trọn số đã thực nhận của nguồn.</li>@endforeach</ul>
        @endif
        <p>Chỉ ghi nhận khi tổng nguồn chưa dùng còn khớp tiền đầu ca. Phiên ca và phiên quỹ được theo dõi riêng.</p></section>
    @endif
    @if($formOpen && !$confirmedInput)<form wire:submit="review" class="space-y-4 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800" dusk="shift-form" data-crm-dirty="true"><h2 class="text-lg font-semibold">Mở ca tại điểm</h2>
        @if(!$activePeriod)<p role="status" class="text-sm text-amber-700">Chưa có kỳ đang vận hành. Quản lý cần tạo và kích hoạt kỳ trước khi mở ca.</p>@endif
        <label class="block text-sm">Điểm bán<select wire:model.live="form.site_id" required dusk="shift-site" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Chọn điểm</option>@foreach($sites as $site)<option value="{{ $site->id }}">{{ $site->code }} · {{ $site->name }}{{ $site->opening_status!=='READY_TO_OPERATE' ? ' · Chưa sẵn sàng' : '' }}</option>@endforeach</select></label>
        <label class="block text-sm">Kỳ đang vận hành<select wire:model="form.business_period_id" required dusk="shift-period" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Chọn kỳ</option>@if($activePeriod)<option value="{{ $activePeriod->id }}">{{ $activePeriod->label }}</option>@endif</select></label>
        <label class="block text-sm">Người chịu trách nhiệm<select wire:model="form.responsible_user_id" required dusk="shift-responsible" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Chọn người được phân công</option>@foreach($people as $person)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach</select></label>
        <p class="text-sm text-zinc-500" dusk="shift-opening-mode">Chế độ máy chủ: {{ ['STOCK_ONLY'=>'Chỉ kho','STOCK_AND_CASH'=>'Kho và tiền','BLOCKED'=>'Chưa được phép mở ca'][$openingContext['mode'] ?? 'STOCK_ONLY'] }}. Máy chủ kiểm tra lại trước khi ghi nhận.</p>
        @if(($openingContext['mode'] ?? '')==='BLOCKED')
            <p class="rounded-lg border border-amber-400 p-3 text-sm" dusk="shift-opening-blocked">{{ match($openingContext['blocked_reason']) {'PAYMENTS_LEGACY_FROZEN'=>'Điểm đã khóa sổ cũ. Hoàn tất kích hoạt trước khi mở ca kho và tiền.','PAYMENTS_NOT_ENABLED'=>'Môi trường chưa cho phép ghi tiền. Không thể mở lại ca chỉ kho.','SITE_NOT_READY'=>'Điểm chưa hoàn tất chốt tồn đầu hoặc chưa hoạt động.',default=>'Cấu hình chuyển sổ chưa hợp lệ. Cần đối chiếu trước khi mở ca.'} }}</p>
        @endif
        @if(($openingContext['mode'] ?? '')==='STOCK_AND_CASH')
            @if($openingContext['permissions']['cash_view'] && $openingContext['permissions']['cash_open'])
                <fieldset class="space-y-3 rounded-lg border p-4" dusk="shift-cash-opening"><legend class="font-semibold">Tiền thực có đầu ca</legend><flux:input wire:model="form.opening_amount" label="Tiền đầu ca (đồng, số nguyên)" inputmode="numeric" required dusk="shift-opening-amount" /><p class="text-sm">Quỹ dương phải bằng tổng nguồn đã xác nhận và chưa dùng. Quỹ 0 xác nhận đã kiểm đếm 0, không dùng lại nguồn đếm 0 cũ. Nguồn bàn giao chỉ người thực nhận được dùng.</p>
                @foreach($openingContext['source_options'] as $source)
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model="form.cash_source_ids" value="{{ $source['id'] }}" dusk="shift-source-{{ $source['id'] }}" /><span>{{ $source['code'] }} · {{ \App\Support\Display\MoneyFormatter::format($source['confirmed_amount']) }} đ · {{ $source['source_kind']==='HANDOVER_RECEIPT' ? 'Đã thực nhận bàn giao' : 'Đã thực nhận cấp tiền' }}</span></label>
                @endforeach
                @if($openingContext['has_more_sources'])
                    <p class="text-sm">Hiển thị 100 nguồn mới nhất. Một lần mở ca chọn tối đa 100 nguồn; nguồn chưa chọn vẫn có thể cấp thêm sau khi mở ca.</p>
                @endif
                </fieldset>
            @else
                <p class="text-sm" role="alert">Mở ca kho và tiền cần quyền xem quỹ và mở quỹ. Quyền mở ca kho không tự cấp quyền quỹ.</p>
            @endif
        @endif
        <div class="flex gap-3"><flux:button variant="primary" type="submit" wire:loading.attr="disabled" dusk="shift-save">Kiểm tra trước khi mở ca</flux:button><flux:button wire:click="cancelForm" type="button">Đóng</flux:button></div><p wire:loading wire:target="post" role="status" class="text-sm text-zinc-500">Đang mở ca...</p>
    </form>@endif
    <x-crm.site-filter :sites="$filterSites" wire:model.live="filterSiteId" dusk="shift-list-site" class="max-w-sm" />
    <label class="block max-w-xs text-sm">Trạng thái<select wire:model.live="status" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Tất cả</option>@foreach($statuses as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-800"><table class="w-full text-left text-sm"><thead class="bg-zinc-50 text-zinc-500 dark:bg-zinc-950"><tr><th class="p-3">Điểm / kỳ</th><th class="p-3">Trạng thái / chế độ</th><th class="p-3">Người chịu trách nhiệm</th><th class="p-3">Giờ mở thực tế</th></tr></thead><tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">@forelse($records as $record)@php($entry=$entries[$record->id])<tr wire:key="shift-{{ $record->id }}"><td class="p-3"><a href="{{ route('crm.shifts.show', $entry['id']) }}" wire:navigate class="font-medium underline underline-offset-4">{{ $entry['site']['code'] }} · {{ $entry['site']['name'] }}</a><p class="mt-1 text-xs text-zinc-500">{{ $entry['period']['label'] }}</p></td><td class="p-3">{{ $statuses[$entry['status']] }}<p class="mt-1 text-xs text-zinc-500">{{ $entry['operating_mode']==='STOCK_ONLY' ? 'Chỉ kho' : 'Kho và tài chính' }}</p></td><td class="p-3">{{ $entry['responsible_user']['name'] }}</td><td class="p-3">{{ \Carbon\CarbonImmutable::parse($entry['opened_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i') }}</td></tr>@empty<tr><td colspan="4" class="p-10 text-center text-zinc-500">Chưa có ca phù hợp trong quyền xem.</td></tr>@endforelse</tbody></table></div>{{ $records->links() }}
</x-crm.financial-command>
