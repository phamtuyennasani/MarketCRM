<div class="min-w-0 w-full space-y-6" dusk="return-financial-resolutions-index">
    <header class="space-y-2"><h1 class="text-2xl font-semibold">Xử lý tài chính hàng trả</h1><p class="text-sm text-zinc-500">Đối chiếu hàng đã nhận, duyệt số giảm nợ và số phải hoàn. Tiền hoàn được theo dõi theo từng lần giao.</p></header>
    <div class="flex max-w-2xl flex-wrap gap-4">
        <x-crm.site-filter :sites="$sites" wire:model.live="siteId" /><flux:select wire:model.live="status" label="Trạng thái quyết định"><option value="">Tất cả</option><option value="PENDING_REVIEW">Chờ đối chiếu</option><option value="APPROVED_PENDING_PAYOUT">Đã duyệt phải hoàn</option><option value="SETTLED">Đã xử lý, không phải chi hoàn</option></flux:select>
        <flux:select wire:model.live="sourceKind" label="Nguồn"><option value="">Tất cả</option><option value="RETURN">Hàng trả</option><option value="VOID">Hủy đơn chưa giao</option></flux:select>
    </div>
    <div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th class="p-3">Phiếu xử lý</th><th class="p-3">Nguồn</th><th class="p-3">Giá trị đã nhận lại</th><th class="p-3">Xử lý hiện tại</th><th class="p-3">Khách hàng</th></tr></thead><tbody>
    @forelse($rows as $row)<tr class="border-t border-zinc-200 dark:border-zinc-800"><td class="p-3"><a class="underline" href="{{ route('crm.return-financial-resolutions.show',$row['id']) }}" wire:navigate>{{ $row['code'] }}</a><p class="mt-1 text-xs text-zinc-500">{{ $sites->find($row['site_id'])?->code }}</p></td><td class="p-3">{{ $row['source_kind']==='RETURN'?'Hàng trả':'Hủy đơn chưa giao' }}</td><td class="p-3 font-mono">{{ \App\Support\Display\MoneyFormatter::format($row['return_value']) }} đ</td><td class="p-3">{{ match($row['effective_financial_status']) {'PENDING_REVIEW'=>'Chờ đối chiếu','PARTIALLY_PAID'=>'Đã hoàn một phần','SETTLED'=>'Đã xử lý đủ',default=>'Đã duyệt, chờ chi hoàn'} }}</td><td class="p-3">@if(isset($row['customer']['name'])){{ $row['customer']['code'] }} · {{ $row['customer']['name'] }}@elseif($row['permissions']['customers_view'])Khách lẻ
@else
Ẩn theo quyền xem khách
@endif
</td></tr>

@empty
<tr><td class="p-6" colspan="5">Chưa có phiếu xử lý phù hợp.</td></tr>
@endforelse

    </tbody></table></div>{{ $rows->links() }}
</div>
