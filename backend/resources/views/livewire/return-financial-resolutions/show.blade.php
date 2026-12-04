<div class="min-w-0 w-full space-y-6" dusk="return-financial-resolution-show">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Xử lý hàng trả · {{ $entry['code'] }}</h1><p>{{ $entry['source_kind']==='RETURN'?'Hàng trả đã nhận':'Đơn hủy đã xác minh chưa giao' }} · {{ match($entry['effective_financial_status']) {'PENDING_REVIEW'=>'Chờ đối chiếu','PARTIALLY_PAID'=>'Đã hoàn một phần','SETTLED'=>'Đã xử lý đủ',default=>'Đã duyệt, chờ chi hoàn'} }}</p></div></header>
    <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" :href="route('crm.return-financial-resolutions.index',['site_id'=>$entry['site_id']])" wire:navigate>Danh sách xử lý</flux:button>@if(isset($entry['sale_id']))<flux:button class="crm-wrap-button" :href="route('crm.sales.show',$entry['sale_id'])" wire:navigate>Đơn bán gốc</flux:button>
@endif
 @if($entry['status']==='PENDING_REVIEW' && $entry['permissions']['approve'])<flux:button class="crm-wrap-button" :href="route('crm.return-financial-resolutions.approve',$entry['id'])" variant="primary" wire:navigate>Đối chiếu và duyệt</flux:button>
@endif
 @if($entry['refund_obligation_id'])<flux:button class="crm-wrap-button" :href="route('crm.refund-obligations.show',$entry['refund_obligation_id'])" wire:navigate>Theo dõi khoản hoàn</flux:button>
@endif
</div>
    @if($entry['status']==='PENDING_REVIEW')<p class="crm-notice" data-tone="warning">Hàng đã được nhận lại. Cần đối chiếu trước khi ghi giảm nợ hoặc duyệt số phải hoàn.</p>
@endif

    <section class="space-y-3"><h2 class="font-semibold">Người xử lý</h2><dl class="crm-record-details grid gap-4 sm:grid-cols-2">
        @foreach(['created_by'=>['Người lập yêu cầu','resolution-creator'],'approved_by'=>['Người duyệt','resolution-approver']] as $field=>$label)
            <div><dt class="text-sm text-zinc-500">{{ $label[0] }}</dt><dd dusk="{{ $label[1] }}">
                @if($entry[$field] !== null)
                    <span>{{ $actors[$entry[$field]] ?? 'Chưa có tên người dùng' }}</span><span class="block break-all font-mono text-xs text-zinc-500">Mã người dùng: {{ $entry[$field] }}</span>
                @else
                    Chưa duyệt
                @endif
            </dd></div>
        @endforeach
    </dl></section>
    @if(isset($entry['quantities']))
        <section class="space-y-3"><h2 class="font-semibold">{{ $entry['status']==='PENDING_REVIEW'?'Khối lượng đang đối chiếu':'Khối lượng tại thời điểm duyệt' }}</h2><dl class="crm-record-details grid gap-4 sm:grid-cols-3">
            @foreach(['source_received_qty'=>'Khối lượng của lần trả hoặc hủy này','sale_received_qty'=>'Tổng khối lượng đã nhận trả của đơn','sale_remaining_returnable_qty'=>'Khối lượng của đơn còn có thể trả'] as $field=>$label)
                <div><dt class="text-sm text-zinc-500">{{ $label }}</dt><dd class="font-mono" dusk="return-resolution-quantity-{{ $field }}">{{ $entry['quantities'][$field] }} kg</dd></div>
            @endforeach
        </dl></section>
    @endif

    <section class="space-y-3"><h2 class="font-semibold">Nguồn đã ghi nhận</h2><dl class="crm-record-details grid gap-4 sm:grid-cols-2"><div><dt class="text-sm text-zinc-500">Giá trị hàng trả hoặc đơn hủy</dt><dd class="font-mono">{{ \App\Support\Display\MoneyFormatter::format($entry['return_value']) }} đ</dd></div><div><dt class="text-sm text-zinc-500">Khách hàng</dt><dd>@if(isset($entry['customer']['name'])){{ $entry['customer']['code'] }} · {{ $entry['customer']['name'] }}@elseif($entry['permissions']['customers_view'])Khách lẻ
@else
Ẩn theo quyền xem khách
@endif
</dd></div><div><dt class="text-sm text-zinc-500">Căn cứ thanh toán</dt><dd>{{ $entry['basis_kind']==='LEGACY'?'Đơn cũ, cần đối chiếu chứng cứ':'Phiếu thu và công nợ của đơn' }}</dd></div><div><dt class="text-sm text-zinc-500">Lý do nhận hàng trả hoặc hủy đơn</dt><dd class="crm-document-reference whitespace-pre-line">{{ $entry['reason'] }}</dd></div></dl></section>
    @if($entry['status']!=='PENDING_REVIEW')<section class="space-y-3"><h2 class="font-semibold">Quyết định đã duyệt</h2><dl class="crm-record-details grid gap-4 sm:grid-cols-2"><div><dt class="text-sm text-zinc-500">Giảm nợ</dt><dd class="font-mono">{{ \App\Support\Display\MoneyFormatter::format($entry['debt_cancel_amount']) }} đ</dd></div><div><dt class="text-sm text-zinc-500">Phải hoàn</dt><dd class="font-mono">{{ \App\Support\Display\MoneyFormatter::format($entry['refund_amount']) }} đ</dd></div>@if(isset($entry['account_balance_before']))<div><dt class="text-sm text-zinc-500">Nợ lúc duyệt</dt><dd class="font-mono">{{ \App\Support\Display\MoneyFormatter::format($entry['account_balance_before']) }} → {{ \App\Support\Display\MoneyFormatter::format($entry['account_balance_after']) }} đ</dd></div>
@endif
<div><dt class="text-sm text-zinc-500">Duyệt lúc</dt><dd>{{ \App\Livewire\Reports\Payments\ReportDisplay::time($entry['approved_at']) }}</dd></div></dl><p class="crm-document-reference whitespace-pre-line">Căn cứ đối chiếu: {{ $entry['evidence_note'] }}</p>@if($entry['legacy_evidence_note'])<p class="crm-document-reference whitespace-pre-line">Căn cứ đơn cũ: {{ $entry['legacy_evidence_note'] }}</p>
@endif
</section>
@endif

    @if(!empty($entry['evidence_receipts']))
        <section class="space-y-3"><h2 class="font-semibold">Phiếu thu đã dùng đối chiếu</h2><ul class="space-y-2">
            @foreach($entry['evidence_receipts'] as $receipt)
                <li dusk="return-evidence-receipt-{{ $receipt['receipt_id'] }}"><a class="crm-document-reference underline" href="{{ route('crm.payment-receipts.show',$receipt['receipt_id']) }}" wire:navigate>{{ $receipt['code'] }}</a> · {{ $receipt['receipt_kind']==='CHECKOUT'?'Thu lúc bán':'Thu nợ' }} · phiên bản đối chiếu {{ $receipt['source_version'] }}</li>
            @endforeach
        </ul></section>
    @endif

    @if($entry['obligation'])<section class="space-y-3"><h2 class="font-semibold">Tiến độ hoàn tiền hiện tại</h2><p>Đã chi {{ \App\Support\Display\MoneyFormatter::format($entry['obligation']['paid_amount']) }} đ · Còn phải hoàn {{ \App\Support\Display\MoneyFormatter::format($entry['obligation']['remaining_amount']) }} đ · Đang dành cho các lần chi chờ xác minh {{ \App\Support\Display\MoneyFormatter::format($entry['obligation']['reserved_amount']) }} đ.</p></section>
@endif

</div>
