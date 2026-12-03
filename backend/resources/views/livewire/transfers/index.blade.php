<div class="min-w-0 w-full space-y-6" dusk="{{ $discrepancies ? 'transfer-discrepancies' : 'transfers' }}-index">
    <header class="crm-page-header"><div class="min-w-0"><h1 class="text-2xl font-semibold">{{ $discrepancies ? 'Thiếu và thừa cần đối chiếu' : 'Điều chuyển giữa các điểm' }}</h1><p class="mt-2 text-sm text-zinc-500">{{ $selectedSite?->name ?? 'Tất cả sạp được cấp quyền' }} · Hàng đang chuyển và hàng quan sát được theo dõi riêng với tồn tại điểm.</p></div>
        @if(!$discrepancies && $canCreate)<flux:button class="crm-wrap-button" :href="route('crm.transfers.create')" variant="primary" wire:navigate dusk="transfer-create">Lập phiếu chuyển</flux:button>@endif</header>
    <x-crm.site-filter :sites="$sites" wire:model.live="filterSiteId" dusk="transfer-site-filter" class="max-w-sm" />
    <div class="crm-filter-bar">
        <flux:input wire:model.live.debounce.300ms="search" label="Mã phiếu chuyển" dusk="transfer-search"/>
        @if($discrepancies)
            <label class="text-sm">Loại khai báo<select wire:model.live="type" class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="">Tất cả</option><option value="SHORT">Thiếu</option><option value="EXCESS">Quan sát thừa</option></select></label>
        @else
            <label class="text-sm">Chiều chuyển<select wire:model.live="direction" dusk="transfer-direction" class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="ALL">Chuyển đi và nhận đến</option><option value="OUTGOING">Chuyển đi</option><option value="INCOMING">Nhận đến</option></select></label>
        @endif
        <label class="text-sm">Trạng thái<select wire:model.live="status" class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="">Tất cả</option>
            @foreach($discrepancies ? ['OPEN'=>'Còn cần xử lý','RESOLVED'=>'Đã có chứng từ xử lý'] : ['DRAFT'=>'Nháp','IN_TRANSIT'=>'Đang chuyển','PARTIALLY_RECEIVED'=>'Nhận một phần','DISCREPANCY'=>'Chờ đối chiếu','COMPLETED'=>'Hoàn tất','CANCELLED'=>'Đã hủy nháp'] as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
        </select></label>
        <flux:input type="datetime-local" wire:model.live="fromAt" label="Từ thời điểm"/>
        <flux:input type="datetime-local" wire:model.live="toAt" label="Đến thời điểm"/>
    </div>
    @if($filterError)<p role="alert" class="crm-notice text-sm" data-tone="warning">{{ $filterError }}</p>@endif
    <div wire:loading.delay role="status" class="text-sm text-zinc-500">Đang đọc chứng từ trong phạm vi điểm…</div>
        <x-crm.table label="Dữ liệu điều chuyển và đối soát"><thead><tr><th>Phiếu / hai đầu</th><th>Trạng thái</th><th class="crm-numeric">{{ $discrepancies ? 'Kg đã khai' : 'Kg xuất' }}</th><th class="crm-numeric">{{ $discrepancies ? 'Kg còn xử lý' : 'Kg đã nhận' }}</th><th class="crm-numeric">{{ $discrepancies ? 'Loại' : 'TRANSIT / quan sát' }}</th></tr></thead><tbody>
            @forelse($records as $entry)
                @php($transfer = $discrepancies ? $entry['transfer'] : $entry)
                <tr><td><a class="font-medium underline underline-offset-4" href="{{ route($discrepancies ? 'crm.transfer-discrepancies.show' : 'crm.transfers.show',$entry['id']) }}" wire:navigate>{{ $transfer['code'] }}</a><p class="mt-1 text-xs text-zinc-500">{{ $transfer['source_site']['name'] }} → {{ $transfer['destination_site']['name'] }}</p></td>
                    <td><x-crm.status-badge :tone="in_array($entry['status'], ['COMPLETED','RESOLVED']) ? 'success' : (in_array($entry['status'], ['IN_TRANSIT','PARTIALLY_RECEIVED','DISCREPANCY','OPEN']) ? 'warning' : 'neutral')">{{ match($entry['status']) {'DRAFT'=>'Nháp','IN_TRANSIT'=>'Đang chuyển','PARTIALLY_RECEIVED'=>'Nhận một phần','DISCREPANCY'=>'Chờ đối chiếu','COMPLETED'=>'Hoàn tất','CANCELLED'=>'Đã hủy nháp','OPEN'=>'Còn cần xử lý',default=>'Đã xử lý'} }}</x-crm.status-badge></td>
                    <td class="crm-numeric font-mono">{{ $discrepancies ? $entry['declared_qty'] : $entry['totals']['dispatched_qty'] }}</td><td class="crm-numeric font-mono">{{ $discrepancies ? $entry['unresolved_qty'] : $entry['totals']['accepted_qty'] }}</td>
                    <td class="crm-numeric">@if($discrepancies){{ $entry['type']==='SHORT' ? 'Thiếu' : 'Quan sát thừa' }} @else<span class="font-mono">{{ $entry['totals']['transit_qty'] }} / {{ $entry['totals']['excess_qty'] }}</span> @endif</td>
                </tr>
            @empty<tr><td colspan="5" class="text-center text-zinc-500">Chưa có chứng từ phù hợp bộ lọc tại điểm này.</td></tr>@endforelse
        </tbody></x-crm.table>{{ $records->links() }}
</div>
