<div class="min-w-0 w-full space-y-6" dusk="refund-obligations-index">
    <header class="space-y-2"><h1 class="text-2xl font-semibold">Các khoản phải hoàn</h1><p class="text-sm text-zinc-500">Theo dõi số đã duyệt, đã thực chi và số đang dành cho các lần giao tiền chờ xác minh.</p></header>
    <div class="flex max-w-2xl flex-wrap gap-4"><x-crm.site-filter :sites="$sites" wire:model.live="siteId" /><flux:select wire:model.live="status" label="Tiến độ"><option value="">Tất cả</option><option value="APPROVED_PENDING_PAYOUT">Chờ chi hoàn</option><option value="PARTIALLY_PAID">Đã hoàn một phần</option><option value="SETTLED">Đã hoàn đủ</option></flux:select><flux:select wire:model.live="sourceType" label="Nguồn"><option value="">Tất cả</option><option value="RETURN">Hàng trả hoặc hủy đơn</option><option value="CORRECTION">Sửa phiếu thu</option></flux:select></div>
    <div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th class="p-3">Nguồn / người nhận</th><th class="p-3">Đã duyệt</th><th class="p-3">Đã chi</th><th class="p-3">Còn phải hoàn</th><th class="p-3">Đang dành</th><th class="p-3">Tiến độ</th><th class="p-3"></th></tr></thead><tbody>
    @forelse($rows as $row)<tr class="border-t border-zinc-200 dark:border-zinc-800"><td class="p-3"><p>{{ $row['source']['source_type']==='RETURN'?'Hàng trả hoặc hủy đơn':'Sửa phiếu thu' }}</p>@include('livewire.refund-payouts.recipient',['recipient'=>$row['recipient']])<p class="mt-1 text-xs text-zinc-500">{{ $sites->find($row['site_id'])?->code }}</p></td>@foreach(['approved_amount','paid_amount','remaining_amount','reserved_amount'] as $field)<td class="p-3 font-mono">{{ \App\Support\Display\MoneyFormatter::format($row[$field]) }} đ</td>
@endforeach
<td class="p-3">{{ match($row['status']) {'PARTIALLY_PAID'=>'Đã hoàn một phần','SETTLED'=>'Đã hoàn đủ',default=>'Chờ chi hoàn'} }}</td><td class="p-3"><a class="underline" href="{{ route('crm.refund-obligations.show',$row['id']) }}" wire:navigate>Xem khoản hoàn</a></td></tr>
@empty
<tr><td class="p-6" colspan="7">Chưa có khoản hoàn phù hợp.</td></tr>
@endforelse

    </tbody></table></div>{{ $rows->links() }}
</div>
