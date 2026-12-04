<div class="min-w-0 w-full space-y-6" dusk="return-financial-resolutions-index">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Xử lý tài chính hàng trả</h1><p class="text-sm text-zinc-500">Đối chiếu hàng đã nhận, duyệt số giảm nợ và số phải hoàn. Tiền hoàn được theo dõi theo từng lần giao.</p></div></header>
    <div class="crm-filter-bar">
        <x-crm.site-filter :sites="$sites" wire:model.live="siteId" /><flux:select wire:model.live="status" label="Trạng thái quyết định"><option value="">Tất cả</option><option value="PENDING_REVIEW">Chờ đối chiếu</option><option value="APPROVED_PENDING_PAYOUT">Đã duyệt phải hoàn</option><option value="SETTLED">Đã xử lý, không phải chi hoàn</option></flux:select>
        <flux:select wire:model.live="sourceKind" label="Nguồn"><option value="">Tất cả</option><option value="RETURN">Hàng trả</option><option value="VOID">Hủy đơn chưa giao</option></flux:select>
    </div>
    <x-crm.table label="Tài chính trả hàng và hoàn tiền"><thead><tr><th>Phiếu xử lý</th><th>Nguồn</th><th class="crm-numeric">Giá trị đã nhận lại</th><th>Xử lý hiện tại</th><th>Khách hàng</th></tr></thead><tbody>
    @forelse($rows as $row)<tr class="border-t border-zinc-200 dark:border-zinc-800"><td><a class="underline" href="{{ route('crm.return-financial-resolutions.show',$row['id']) }}" wire:navigate>{{ $row['code'] }}</a><p class="mt-1 text-xs text-zinc-500">{{ $sites->find($row['site_id'])?->code }}</p></td><td>{{ $row['source_kind']==='RETURN'?'Hàng trả':'Hủy đơn chưa giao' }}</td><td class="crm-numeric font-mono">{{ \App\Support\Display\MoneyFormatter::format($row['return_value']) }} đ</td><td>{{ match($row['effective_financial_status']) {'PENDING_REVIEW'=>'Chờ đối chiếu','PARTIALLY_PAID'=>'Đã hoàn một phần','SETTLED'=>'Đã xử lý đủ',default=>'Đã duyệt, chờ chi hoàn'} }}</td><td>@if(isset($row['customer']['name'])){{ $row['customer']['code'] }} · {{ $row['customer']['name'] }}@elseif($row['permissions']['customers_view'])Khách lẻ
@else
Ẩn theo quyền xem khách
@endif
</td></tr>

@empty
<tr><td colspan="5">Chưa có phiếu xử lý phù hợp.</td></tr>
@endforelse

    </tbody></x-crm.table>{{ $rows->links() }}
</div>
