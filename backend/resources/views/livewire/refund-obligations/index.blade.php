<div class="min-w-0 w-full space-y-6" dusk="refund-obligations-index">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Các khoản phải hoàn</h1><p class="text-sm text-zinc-500">Theo dõi số đã duyệt, đã thực chi và số đang dành cho các lần giao tiền chờ xác minh.</p></div></header>
    <div class="crm-filter-bar"><x-crm.site-filter :sites="$sites" wire:model.live="siteId" /><flux:select wire:model.live="status" label="Tiến độ"><option value="">Tất cả</option><option value="APPROVED_PENDING_PAYOUT">Chờ chi hoàn</option><option value="PARTIALLY_PAID">Đã hoàn một phần</option><option value="SETTLED">Đã hoàn đủ</option></flux:select><flux:select wire:model.live="sourceType" label="Nguồn"><option value="">Tất cả</option><option value="RETURN">Hàng trả hoặc hủy đơn</option><option value="CORRECTION">Sửa phiếu thu</option></flux:select></div>
    <x-crm.table label="Tài chính trả hàng và hoàn tiền"><thead><tr><th>Nguồn / người nhận</th><th class="crm-numeric">Đã duyệt</th><th class="crm-numeric">Đã chi</th><th class="crm-numeric">Còn phải hoàn</th><th class="crm-numeric">Đang dành</th><th>Tiến độ</th><th></th></tr></thead><tbody>
    @forelse($rows as $row)<tr class="border-t border-zinc-200 dark:border-zinc-800"><td><p>{{ $row['source']['source_type']==='RETURN'?'Hàng trả hoặc hủy đơn':'Sửa phiếu thu' }}</p>@include('livewire.refund-payouts.recipient',['recipient'=>$row['recipient']])<p class="mt-1 text-xs text-zinc-500">{{ $sites->find($row['site_id'])?->code }}</p></td>@foreach(['approved_amount','paid_amount','remaining_amount','reserved_amount'] as $field)<td class="crm-numeric font-mono">{{ \App\Support\Display\MoneyFormatter::format($row[$field]) }} đ</td>
@endforeach
<td>{{ match($row['status']) {'PARTIALLY_PAID'=>'Đã hoàn một phần','SETTLED'=>'Đã hoàn đủ',default=>'Chờ chi hoàn'} }}</td><td><a class="underline" href="{{ route('crm.refund-obligations.show',$row['id']) }}" wire:navigate>Xem khoản hoàn</a></td></tr>
@empty
<tr><td colspan="7">Chưa có khoản hoàn phù hợp.</td></tr>
@endforelse

    </tbody></x-crm.table>{{ $rows->links() }}
</div>
