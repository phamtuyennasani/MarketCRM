<div class="min-w-0 w-full space-y-6" dusk="{{ $discrepancies ? 'transfer-discrepancies' : 'transfers' }}-index">
    <header class="flex flex-wrap items-start justify-between gap-4 border-b border-zinc-200 pb-6 dark:border-zinc-800">
        <div><h1 class="text-2xl font-semibold">{{ $discrepancies ? 'Thiếu và thừa cần đối chiếu' : 'Điều chuyển giữa các điểm' }}</h1><p class="mt-2 text-sm text-zinc-500">{{ $selectedSite?->name ?? 'Tất cả sạp được cấp quyền' }} · Hàng đang chuyển và hàng quan sát được theo dõi riêng với tồn tại điểm.</p></div>
        @if(!$discrepancies && $canCreate)<flux:button :href="route('crm.transfers.create')" variant="primary" wire:navigate dusk="transfer-create">Lập phiếu chuyển</flux:button>@endif
    </header>
    <x-crm.site-filter :sites="$sites" wire:model.live="filterSiteId" dusk="transfer-site-filter" class="max-w-sm" />
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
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
    @if($filterError)<p role="alert" class="rounded-lg border border-amber-300 p-4 text-sm">{{ $filterError }}</p>@endif
    <div wire:loading.delay role="status" class="text-sm text-zinc-500">Đang đọc chứng từ trong phạm vi điểm…</div>
        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-800"><table class="w-full text-left text-sm"><thead class="bg-zinc-50 text-zinc-500 dark:bg-zinc-950"><tr><th class="p-3">Phiếu / hai đầu</th><th class="p-3">Trạng thái</th><th class="p-3 text-right">{{ $discrepancies ? 'Kg đã khai' : 'Kg xuất' }}</th><th class="p-3 text-right">{{ $discrepancies ? 'Kg còn xử lý' : 'Kg đã nhận' }}</th><th class="p-3 text-right">{{ $discrepancies ? 'Loại' : 'TRANSIT / quan sát' }}</th></tr></thead><tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
            @forelse($records as $entry)
                @php($transfer = $discrepancies ? $entry['transfer'] : $entry)
                <tr><td class="p-3"><a class="font-medium underline underline-offset-4" href="{{ route($discrepancies ? 'crm.transfer-discrepancies.show' : 'crm.transfers.show',$entry['id']) }}" wire:navigate>{{ $transfer['code'] }}</a><p class="mt-1 text-xs text-zinc-500">{{ $transfer['source_site']['name'] }} → {{ $transfer['destination_site']['name'] }}</p></td>
                    <td class="p-3">{{ match($entry['status']) {'DRAFT'=>'Nháp','IN_TRANSIT'=>'Đang chuyển','PARTIALLY_RECEIVED'=>'Nhận một phần','DISCREPANCY'=>'Chờ đối chiếu','COMPLETED'=>'Hoàn tất','CANCELLED'=>'Đã hủy nháp','OPEN'=>'Còn cần xử lý',default=>'Đã xử lý'} }}</td>
                    <td class="p-3 text-right font-mono">{{ $discrepancies ? $entry['declared_qty'] : $entry['totals']['dispatched_qty'] }}</td><td class="p-3 text-right font-mono">{{ $discrepancies ? $entry['unresolved_qty'] : $entry['totals']['accepted_qty'] }}</td>
                    <td class="p-3 text-right">@if($discrepancies){{ $entry['type']==='SHORT' ? 'Thiếu' : 'Quan sát thừa' }} @else<span class="font-mono">{{ $entry['totals']['transit_qty'] }} / {{ $entry['totals']['excess_qty'] }}</span> @endif</td>
                </tr>
            @empty<tr><td colspan="5" class="p-10 text-center text-zinc-500">Chưa có chứng từ phù hợp bộ lọc tại điểm này.</td></tr>@endforelse
        </tbody></table></div>{{ $records->links() }}
</div>
