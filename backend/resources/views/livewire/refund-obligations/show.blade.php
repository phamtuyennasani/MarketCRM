<div class="min-w-0 w-full space-y-6" dusk="refund-obligation-show">
    <header class="space-y-2"><h1 class="text-2xl font-semibold">Theo dõi khoản hoàn</h1><p>{{ match($entry['status']) {'PARTIALLY_PAID'=>'Đã hoàn một phần','SETTLED'=>'Đã hoàn đủ',default=>'Đã duyệt, chờ chi hoàn'} }} · {{ $entry['source']['source_type']==='RETURN'?'Từ hàng trả hoặc hủy đơn':'Từ sửa phiếu thu' }}</p>@include('livewire.refund-payouts.recipient',['recipient'=>$entry['recipient']])</header>
    <section class="space-y-2"><h2 class="font-semibold">Người duyệt khoản hoàn</h2><p dusk="refund-obligation-approver">{{ $actors[$entry['source']['approved_by']] ?? 'Chưa có tên người dùng' }}<span class="block break-all font-mono text-xs text-zinc-500">Mã người dùng: {{ $entry['source']['approved_by'] }}</span></p><p>{{ $entry['source']['approved_at'] }}</p></section>
    <div class="flex flex-wrap gap-3"><flux:button :href="route('crm.refund-obligations.index',['site_id'=>$entry['site_id']])" wire:navigate>Danh sách khoản hoàn</flux:button>@if($entry['source']['source_type']==='RETURN')<flux:button :href="route('crm.return-financial-resolutions.show',$entry['source']['source_id'])" wire:navigate>Quyết định đã duyệt</flux:button>
@else
<flux:button :href="route('crm.settlement-corrections.show',$entry['source']['source_id'])" wire:navigate>Yêu cầu sửa đã duyệt</flux:button>
@endif
 @if($entry['permissions']['pay'] && $entry['available_amount']!=='0')<flux:button :href="route('crm.refund-obligations.intent',$entry['id'])" variant="primary" wire:navigate>Lập lần giao tiền</flux:button>
@endif
</div>
    <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">@foreach(['approved_amount'=>'Số đã duyệt phải hoàn','paid_amount'=>'Số đã thực chi','remaining_amount'=>'Còn phải hoàn','reserved_amount'=>'Đang dành cho lần chi chờ xác minh','available_amount'=>'Có thể lập lần giao mới'] as $field=>$label)<div class="border-b border-zinc-200 pb-3 dark:border-zinc-800"><dt class="text-sm text-zinc-500">{{ $label }}</dt><dd class="font-mono text-lg" dusk="refund-{{ str_replace('_','-',$field) }}">{{ \App\Support\Display\MoneyFormatter::format($entry[$field]) }} đ</dd></div>
@endforeach
</dl>
    @if($entry['pending_count'])<p class="rounded-lg border border-amber-300 p-3">Có {{ $entry['pending_count'] }} lần giao tiền đang chờ xác minh. Kiểm tra đúng lần đã lưu trước khi xác nhận hoặc lập lần giao mới.</p>
@endif

    <section class="space-y-3"><h2 class="font-semibold">Các lần giao tiền · {{ $entry['intents_meta']['total'] }} lần</h2><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th class="p-3">Lần giao</th><th class="p-3">Số đã dành</th><th class="p-3">Trạng thái</th><th class="p-3">Người phụ trách giao</th><th class="p-3">Người ghi kết quả</th><th class="p-3">Lưu lúc</th></tr></thead><tbody>@forelse($entry['intents'] as $intent)<tr class="border-t border-zinc-200 dark:border-zinc-800"><td class="p-3"><a class="underline" href="{{ route('crm.refund-payouts.show',$intent['id']) }}" wire:navigate>{{ $intent['code'] }}</a></td><td class="p-3 font-mono">{{ \App\Support\Display\MoneyFormatter::format($intent['amount']) }} đ</td><td class="p-3">{{ match($intent['status']) {'POSTED'=>'Đã ghi số thực giao','CANCELLED'=>'Đã xác minh chưa giao và hủy',default=>'Chờ xác minh việc giao tiền'} }}</td><td class="p-3" dusk="refund-intent-cashier-{{ $intent['id'] }}">{{ $actors[$intent['cashier_id']] ?? 'Chưa có tên người dùng' }}<span class="block break-all font-mono text-xs text-zinc-500">Mã người dùng: {{ $intent['cashier_id'] }}</span></td><td class="p-3">
    @if($intent['finalized_by'] !== null)
        {{ $actors[$intent['finalized_by']] ?? 'Chưa có tên người dùng' }}<span class="block break-all font-mono text-xs text-zinc-500">Mã người dùng: {{ $intent['finalized_by'] }}</span>
    @else
        Chưa ghi kết quả
    @endif
    </td><td class="p-3">{{ $intent['created_at'] }}</td></tr>
@empty
<tr><td class="p-6" colspan="6">Không có lần giao tiền trên trang này.</td></tr>
@endforelse
</tbody></table></div></section>
    <section class="space-y-3"><h2 class="font-semibold">Số thực chi đã ghi · {{ $entry['payouts_meta']['total'] }} phiếu</h2><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th class="p-3">Phiếu chi</th><th class="p-3">Số thực giao</th><th class="p-3">Người thực giao</th><th class="p-3">Đối chiếu phần còn lại</th><th class="p-3">Ghi lúc</th></tr></thead><tbody>@forelse($entry['payouts'] as $payout)<tr class="border-t border-zinc-200 dark:border-zinc-800"><td class="p-3"><a class="underline" href="{{ route('crm.refund-payouts.show',$payout['payout_intent_id']) }}" wire:navigate>{{ $payout['code'] }}</a></td><td class="p-3 font-mono">{{ \App\Support\Display\MoneyFormatter::format($payout['amount']) }} đ</td><td class="p-3" dusk="refund-payout-cashier-{{ $payout['id'] }}">{{ $actors[$payout['cashier_id']] ?? 'Chưa có tên người dùng' }}<span class="block break-all font-mono text-xs text-zinc-500">Mã người dùng: {{ $payout['cashier_id'] }}</span></td><td class="p-3">@if($payout['remainder_not_delivered'])<p>Đã xác minh phần còn lại chưa giao.</p><p class="whitespace-pre-line">{{ $payout['remainder_reason'] }}</p>
@else
Đã giao đủ số của lần chi.
@endif
</td><td class="p-3">{{ $payout['posted_at'] }}</td></tr>
@empty
<tr><td class="p-6" colspan="5">Không có phiếu thực chi trên trang này.</td></tr>
@endforelse
</tbody></table></div></section>{{ $history->links() }}
</div>
