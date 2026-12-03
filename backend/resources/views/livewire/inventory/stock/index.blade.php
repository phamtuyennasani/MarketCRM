<div class="min-w-0 w-full space-y-6" dusk="stock-index">
    <x-crm.page-header title="Tồn kho trong quyền xem" description="Bán được và tạm giữ được theo dõi riêng. Tồn lịch sử tính từ sổ kho đến đúng mốc đã chọn." />
    @include('livewire.inventory.site-filter')
    <div class="crm-filter-bar"><label class="text-sm font-medium">Nội dung<select wire:model.live="tab" dusk="stock-tab" class="mt-2 block w-full border px-3 py-2"><option value="balances">Tồn theo lô</option><option value="movements">Lịch sử nhập xuất</option></select></label><label class="text-sm font-medium">Tình trạng<select wire:model.live="condition" dusk="stock-condition" class="mt-2 block w-full border px-3 py-2"><option value="">Tất cả</option><option value="SELLABLE">Bán được</option><option value="HOLD">Tạm giữ</option></select></label><flux:input type="datetime-local" step="1" wire:model.live.debounce.500ms="asOf" :label="'Tồn đến mốc ('.config('crm.business_timezone').')'"/></div>
    @if($filterError)<x-crm.notice tone="danger">{{ $filterError }}</x-crm.notice>@endif
    <p class="text-sm text-zinc-500">{{ $asOf ? 'Dữ liệu đến mốc '.$asOf : 'Tồn hiện tại · Mốc cập nhật từng dòng bên dưới' }}</p>
    <x-crm.table label="Tồn và lịch sử nhập xuất theo lô">
        <thead><tr><th>Sản phẩm / lô</th><th>Điểm</th><th>Tình trạng</th><th class="crm-numeric">{{ $tab==='movements' ? 'Tăng / giảm kg' : 'Tồn kg' }}</th><th>{{ $tab==='movements' ? 'Giờ ghi sổ' : 'Cập nhật' }}</th></tr></thead>
        <tbody>
            @forelse($records as $row)
                <tr>
                    <td><a href="{{ route('crm.lots.show', ['lot'=>$row['lot']['id'],'site_id'=>$row['site_id']]) }}" wire:navigate class="font-medium underline">{{ $row['lot']['product']['name'] }}</a><p class="mt-1 text-xs text-zinc-500">{{ $row['lot']['lot_code'] }}</p></td>
                    <td>{{ $sites->firstWhere('id', $row['site_id'])->code }} · {{ $sites->firstWhere('id', $row['site_id'])->name }}</td>
                    <td><x-crm.status-badge :tone="$row['condition']==='SELLABLE' ? 'success' : 'warning'">{{ $row['condition']==='SELLABLE' ? 'Bán được' : 'Tạm giữ' }}</x-crm.status-badge></td>
                    <td class="crm-numeric font-medium">{{ $row['qty_delta'] ?? $row['qty'] }}</td>
                    <td class="whitespace-nowrap text-xs text-zinc-500">{{ \Carbon\CarbonImmutable::parse($row['posted_at'] ?? $row['updated_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s') }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><x-crm.empty-state title="Chưa có dữ liệu kho phù hợp." description="Thử chọn sạp, tình trạng hoặc mốc thời gian khác để tiếp tục tra cứu." icon="archive-box" /></td></tr>
            @endforelse
        </tbody>
    </x-crm.table>
    {{ $records->links() }}
</div>
