<div class="min-w-0 w-full space-y-6" dusk="cutovers-index">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><p class="text-sm text-zinc-500">Chuyển từ sổ kho sang kho và tiền</p><h1 class="text-2xl font-semibold">Chuyển sổ tài chính</h1><p>Chuẩn bị → khóa sổ kho cũ → đối chiếu nợ đầu từng khách → kích hoạt. Không suy nợ từ tổng đơn cũ.</p></div></header>
    <div class="crm-filter-bar"><x-crm.site-filter :sites="$sites" wire:model.live="siteId" dusk="cutover-site" /><label class="text-sm">Trạng thái<select wire:model.live="state" class="mt-1 block rounded-md border bg-transparent px-3 py-2"><option value="">Tất cả</option><option value="PREPARING">Đang chuẩn bị</option><option value="LEGACY_FROZEN">Đã khóa sổ cũ</option><option value="ACTIVE">Đã kích hoạt</option></select></label>
    @if($siteId !== '')
        <flux:button class="crm-wrap-button" :href="route('crm.cutovers.prepare', ['site_id'=>$siteId])" wire:navigate dusk="cutover-prepare-link">Chuẩn bị chuyển sổ</flux:button>
    @endif
    </div>
    <x-crm.table label="Quỹ tiền mặt và bàn giao"><thead><tr><th>Đợt</th><th>Trạng thái</th><th>Mốc dự kiến</th><th>Mốc khóa thực tế</th></tr></thead><tbody>
    @forelse($records as $entry)
        <tr class="border-t"><td><a href="{{ route('crm.cutovers.show', $entry['id']) }}" wire:navigate class="font-medium underline">{{ $entry['code'] }}</a><p class="mt-1 text-xs text-zinc-500">{{ $sites->find($entry['site_id'])?->code }}</p></td><td>{{ ['PREPARING'=>'Đang chuẩn bị','LEGACY_FROZEN'=>'Đã khóa sổ cũ','ACTIVE'=>'Đã kích hoạt','CANCELLED'=>'Đã hủy'][$entry['state']] }} · v{{ $entry['version'] }}</td><td>{{ $entry['proposed_cutoff_at'] ? \App\Livewire\Reports\Payments\ReportDisplay::time($entry['proposed_cutoff_at']) : 'Chưa đề xuất' }}</td><td>{{ $entry['final_cutoff_at'] ? \App\Livewire\Reports\Payments\ReportDisplay::time($entry['final_cutoff_at']) : 'Chưa khóa' }}</td></tr>
    @empty
        <tr><td colspan="4" class="text-zinc-500">Chưa có đợt chuyển sổ trong bộ lọc.</td></tr>
    @endforelse
    </tbody></x-crm.table>{{ $records->links() }}
</div>
