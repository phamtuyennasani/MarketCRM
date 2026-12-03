<div class="min-w-0 w-full space-y-6" dusk="cutovers-index">
    <header class="space-y-3 border-b pb-6"><p class="text-sm text-zinc-500">Chuyển từ sổ kho sang kho và tiền</p><h1 class="text-2xl font-semibold">Chuyển sổ tài chính</h1><p>Chuẩn bị → khóa sổ kho cũ → đối chiếu nợ đầu từng khách → kích hoạt. Không suy nợ từ tổng đơn cũ.</p></header>
    <div class="flex flex-wrap items-end gap-4"><x-crm.site-filter :sites="$sites" wire:model.live="siteId" dusk="cutover-site" /><label class="text-sm">Trạng thái<select wire:model.live="state" class="mt-1 block rounded-md border bg-transparent px-3 py-2"><option value="">Tất cả</option><option value="PREPARING">Đang chuẩn bị</option><option value="LEGACY_FROZEN">Đã khóa sổ cũ</option><option value="ACTIVE">Đã kích hoạt</option></select></label>
    @if($siteId !== '')
        <flux:button :href="route('crm.cutovers.prepare', ['site_id'=>$siteId])" wire:navigate dusk="cutover-prepare-link">Chuẩn bị chuyển sổ</flux:button>
    @endif
    </div>
    <div class="overflow-x-auto rounded-lg border"><table class="w-full text-left text-sm"><thead><tr><th class="p-3">Đợt</th><th class="p-3">Trạng thái</th><th class="p-3">Mốc dự kiến</th><th class="p-3">Mốc khóa thực tế</th></tr></thead><tbody>
    @forelse($records as $entry)
        <tr class="border-t"><td class="p-3"><a href="{{ route('crm.cutovers.show', $entry['id']) }}" wire:navigate class="font-medium underline">{{ $entry['code'] }}</a><p class="mt-1 text-xs text-zinc-500">{{ $sites->find($entry['site_id'])?->code }}</p></td><td class="p-3">{{ ['PREPARING'=>'Đang chuẩn bị','LEGACY_FROZEN'=>'Đã khóa sổ cũ','ACTIVE'=>'Đã kích hoạt','CANCELLED'=>'Đã hủy'][$entry['state']] }} · v{{ $entry['version'] }}</td><td class="p-3">{{ $entry['proposed_cutoff_at'] ?? 'Chưa đề xuất' }}</td><td class="p-3">{{ $entry['final_cutoff_at'] ?? 'Chưa khóa' }}</td></tr>
    @empty
        <tr><td colspan="4" class="p-6 text-zinc-500">Chưa có đợt chuyển sổ trong bộ lọc.</td></tr>
    @endforelse
    </tbody></table></div>{{ $records->links() }}
</div>
