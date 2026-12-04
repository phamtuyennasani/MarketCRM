<div class="min-w-0 w-full space-y-6" dusk="refund-obligation-show">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Theo dõi khoản hoàn</h1><p>{{ match($entry['status']) {'PARTIALLY_PAID'=>'Đã hoàn một phần','SETTLED'=>'Đã hoàn đủ',default=>'Đã duyệt, chờ chi hoàn'} }} · {{ $entry['source']['source_type']==='RETURN'?'Từ hàng trả hoặc hủy đơn':'Từ sửa phiếu thu' }}</p>@include('livewire.refund-payouts.recipient',['recipient'=>$entry['recipient']])</div></header>
    <section class="space-y-2"><h2 class="font-semibold">Người duyệt khoản hoàn</h2><p dusk="refund-obligation-approver">{{ $actors[$entry['source']['approved_by']] ?? 'Chưa có tên người dùng' }}<span class="block break-all font-mono text-xs text-zinc-500">Mã người dùng: {{ $entry['source']['approved_by'] }}</span></p><p>{{ \App\Livewire\Reports\Payments\ReportDisplay::time($entry['source']['approved_at']) }}</p></section>
    <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" :href="route('crm.refund-obligations.index',['site_id'=>$entry['site_id']])" wire:navigate>Danh sách khoản hoàn</flux:button>@if($entry['source']['source_type']==='RETURN')<flux:button class="crm-wrap-button" :href="route('crm.return-financial-resolutions.show',$entry['source']['source_id'])" wire:navigate>Quyết định đã duyệt</flux:button>
@else
<flux:button class="crm-wrap-button" :href="route('crm.settlement-corrections.show',$entry['source']['source_id'])" wire:navigate>Yêu cầu sửa đã duyệt</flux:button>
@endif
 @if($entry['permissions']['pay'] && $entry['available_amount']!=='0')<flux:button class="crm-wrap-button" :href="route('crm.refund-obligations.intent',$entry['id'])" variant="primary" wire:navigate>Lập lần giao tiền</flux:button>
@endif
</div>
    <dl class="crm-receipt-summary crm-record-details grid gap-4 sm:grid-cols-2 lg:grid-cols-3">@foreach(['approved_amount'=>'Số đã duyệt phải hoàn','paid_amount'=>'Số đã thực chi','remaining_amount'=>'Còn phải hoàn','reserved_amount'=>'Đang dành cho lần chi chờ xác minh','available_amount'=>'Có thể lập lần giao mới'] as $field=>$label)<div class="border-b border-zinc-200 pb-3 dark:border-zinc-800"><dt class="text-sm text-zinc-500">{{ $label }}</dt><dd class="font-mono text-lg" dusk="refund-{{ str_replace('_','-',$field) }}">{{ \App\Support\Display\MoneyFormatter::format($entry[$field]) }} đ</dd></div>
@endforeach
</dl>
    @if($entry['pending_count'])<p class="crm-notice" data-tone="warning">Có {{ $entry['pending_count'] }} lần giao tiền đang chờ xác minh. Kiểm tra đúng lần đã lưu trước khi xác nhận hoặc lập lần giao mới.</p>
@endif

    <section class="space-y-3"><h2 class="font-semibold">Các lần giao tiền · {{ $entry['intents_meta']['total'] }} lần</h2><x-crm.table label="Tài chính trả hàng và hoàn tiền"><thead><tr><th>Lần giao</th><th class="crm-numeric">Số đã dành</th><th>Trạng thái</th><th>Người phụ trách giao</th><th>Người ghi kết quả</th><th>Lưu lúc</th></tr></thead><tbody>@forelse($entry['intents'] as $intent)<tr class="border-t border-zinc-200 dark:border-zinc-800"><td><a class="underline" href="{{ route('crm.refund-payouts.show',$intent['id']) }}" wire:navigate>{{ $intent['code'] }}</a></td><td class="crm-numeric font-mono">{{ \App\Support\Display\MoneyFormatter::format($intent['amount']) }} đ</td><td>{{ match($intent['status']) {'POSTED'=>'Đã ghi số thực giao','CANCELLED'=>'Đã xác minh chưa giao và hủy',default=>'Chờ xác minh việc giao tiền'} }}</td><td dusk="refund-intent-cashier-{{ $intent['id'] }}">{{ $actors[$intent['cashier_id']] ?? 'Chưa có tên người dùng' }}<span class="block break-all font-mono text-xs text-zinc-500">Mã người dùng: {{ $intent['cashier_id'] }}</span></td><td>
    @if($intent['finalized_by'] !== null)
        {{ $actors[$intent['finalized_by']] ?? 'Chưa có tên người dùng' }}<span class="block break-all font-mono text-xs text-zinc-500">Mã người dùng: {{ $intent['finalized_by'] }}</span>
    @else
        Chưa ghi kết quả
    @endif
    </td><td>{{ \App\Livewire\Reports\Payments\ReportDisplay::time($intent['created_at']) }}</td></tr>
@empty
<tr><td colspan="6">Không có lần giao tiền trên trang này.</td></tr>
@endforelse
</tbody></x-crm.table></section>
    <section class="space-y-3"><h2 class="font-semibold">Số thực chi đã ghi · {{ $entry['payouts_meta']['total'] }} phiếu</h2><x-crm.table label="Tài chính trả hàng và hoàn tiền"><thead><tr><th>Phiếu chi</th><th class="crm-numeric">Số thực giao</th><th>Người thực giao</th><th>Đối chiếu phần còn lại</th><th>Ghi lúc</th></tr></thead><tbody>@forelse($entry['payouts'] as $payout)<tr class="border-t border-zinc-200 dark:border-zinc-800"><td><a class="underline" href="{{ route('crm.refund-payouts.show',$payout['payout_intent_id']) }}" wire:navigate>{{ $payout['code'] }}</a></td><td class="crm-numeric font-mono">{{ \App\Support\Display\MoneyFormatter::format($payout['amount']) }} đ</td><td dusk="refund-payout-cashier-{{ $payout['id'] }}">{{ $actors[$payout['cashier_id']] ?? 'Chưa có tên người dùng' }}<span class="block break-all font-mono text-xs text-zinc-500">Mã người dùng: {{ $payout['cashier_id'] }}</span></td><td>@if($payout['remainder_not_delivered'])<p>Đã xác minh phần còn lại chưa giao.</p><p class="crm-document-reference whitespace-pre-line">{{ $payout['remainder_reason'] }}</p>
@else
Đã giao đủ số của lần chi.
@endif
</td><td>{{ \App\Livewire\Reports\Payments\ReportDisplay::time($payout['posted_at']) }}</td></tr>
@empty
<tr><td colspan="5">Không có phiếu thực chi trên trang này.</td></tr>
@endforelse
</tbody></x-crm.table></section>{{ $history->links() }}
</div>
