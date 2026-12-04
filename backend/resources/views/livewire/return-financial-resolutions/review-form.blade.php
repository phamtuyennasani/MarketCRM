<x-crm.financial-command dusk="return-resolution-review-form">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Duyệt tài chính phần trả hoặc đảo</h1><p>{{ $entry['code'] }} · Giá trị cần xử lý: <strong>{{ $entry['return_value'] }} đ</strong>.</p><p>Hàng và doanh thu đã xử lý ở chứng từ nguồn. Bước duyệt này chỉ xác nhận giảm nợ và nghĩa vụ hoàn; chưa giao tiền.</p><flux:button class="crm-wrap-button" :href="route('crm.return-financial-resolutions.show',$resolutionId)" wire:navigate>Xem hồ sơ</flux:button></div></header>
    @if(isset($entry['customer']))<p>Khách: <strong>{{ $entry['customer']['code'] }} · {{ $entry['customer']['name'] }}</strong></p> @endif
    <section class="crm-section space-y-2"><h2 class="font-semibold">Căn cứ đang có</h2><p>Giá trị đơn hợp lệ: {{ $entry['approval_context']['value'] }} đ · Tổng hàng đã nhận trả/đảo: {{ $entry['approval_context']['received_value'] }} đ.</p><p>Đã duyệt trước: hoàn {{ $entry['approval_context']['prior_refund_amount'] }} đ · Giảm nợ {{ $entry['approval_context']['prior_debt_cancel_amount'] }} đ.</p>
        @if(isset($entry['quantities']))
            <p dusk="return-source-quantities">Chứng từ này đã nhận lại {{ $entry['quantities']['source_received_qty'] }} kg · Cả đơn đã nhận lại {{ $entry['quantities']['sale_received_qty'] }} kg · Còn có thể nhận trả {{ $entry['quantities']['sale_remaining_returnable_qty'] }} kg.</p>
        @endif
        @if($entry['approval_context']['mode']==='KNOWN_PAYMENT')<p>Phần mua hàng theo lần thanh toán đã đối soát: đã trả {{ $entry['approval_context']['effective_paid_amount'] }} đ · Ghi nợ {{ $entry['approval_context']['effective_credit_amount'] }} đ.</p><p>Thu nợ cũ cùng phiếu: {{ $entry['approval_context']['old_debt_collection_amount'] }} đ, được đối chiếu riêng với phần mua hàng.</p>
        @else<p>Đơn cũ chưa có lịch sử thanh toán xác nhận. Cần ghi căn cứ đã kiểm tra; giảm nợ cần chứng từ nợ đầu và giới hạn riêng của đơn.</p> @endif
        @if($entry['current_account'])<p>Nợ hiện tại tại điểm: {{ $entry['current_account']['balance'] }} đ.</p> @endif
    </section>

    @if($entry['status']==='PENDING_REVIEW' && $entry['permissions']['approve'] && $entry['permissions']['sales_view'])
        <div class="crm-section crm-form-width grid gap-4 md:grid-cols-2">
            <flux:input wire:model.live="form.confirmed_remaining_paid_amount" inputmode="numeric" label="Xác nhận phần đơn còn lại đã thanh toán (đ)" dusk="return-remaining-paid"/>
            <flux:input wire:model.live="form.confirmed_remaining_unpaid_amount" inputmode="numeric" label="Xác nhận phần đơn còn lại chưa thanh toán (đ)" dusk="return-remaining-unpaid"/>
            <flux:input wire:model.live="form.confirmed_paid_amount" inputmode="numeric" label="Phần hàng trả đã thanh toán (đ)" dusk="return-confirmed-paid"/>
            <flux:input wire:model.live="form.confirmed_unpaid_amount" inputmode="numeric" label="Phần hàng trả chưa thanh toán (đ)" dusk="return-confirmed-unpaid"/>
            <flux:input wire:model.live="form.refund_amount" inputmode="numeric" label="Số duyệt hoàn tiền (F, đ)" dusk="return-refund-amount"/>
            <flux:input wire:model.live="form.debt_cancel_amount" inputmode="numeric" label="Số giảm nợ (C, đ)" dusk="return-debt-cancel"/>
            <p class="text-sm sm:col-span-2">Số hoàn và số giảm nợ phải khớp hai phần đã xác nhận, tổng bằng {{ $entry['return_value'] }} đ. Các lần thu nợ về sau cần được đối chiếu theo chứng cứ, không tự chia theo tỷ lệ.</p>
            <flux:textarea wire:model.live="form.reason" label="Lý do quyết định" rows="3" dusk="return-resolution-reason"/>
            <flux:textarea wire:model.live="form.evidence_note" label="Căn cứ đối chiếu đã xác minh" rows="3" dusk="return-evidence-note"/>
            @if($entry['permissions']['customers_view'])<div class="space-y-2 sm:col-span-2"><flux:input wire:model.live.debounce.300ms="receiptSearch" label="Tìm mã phiếu thu làm căn cứ"/><label class="block text-sm font-medium" for="return-evidence-receipts">Phiếu thu của đúng khách và điểm (tối đa 50 kết quả tìm)</label><select id="return-evidence-receipts" wire:model.live="form.evidence_receipt_ids" multiple class="w-full rounded-lg border border-zinc-300 bg-white p-2 dark:border-zinc-700 dark:bg-zinc-900">@foreach($receipts as $receipt)<option value="{{ $receipt['id'] }}">{{ $receipt['code'] }} · {{ $receipt['kind'] }}</option>@endforeach</select><p class="text-xs text-zinc-500">Có thể chọn nhiều phiếu đã xác minh. Không gán tiền thu nợ của phiếu cho đơn chỉ từ số dư hiện tại.</p></div>
                @if(($entry['customer_id']??null)===null)<flux:input wire:model.live="form.recipient_reference" label="Người nhận hoàn đã xác minh" dusk="return-recipient-reference"/> @endif
            @endif
            @if($entry['approval_context']['mode']==='LEGACY')<div class="crm-section space-y-3 md:col-span-2">@if($opening)<flux:checkbox wire:model.live="form.use_opening" :label="'Dùng chứng từ nợ đầu '.$opening['code'].' ('.$opening['opening_amount'].' đ)'" dusk="return-use-opening"/><flux:input wire:model.live="form.legacy_sale_unpaid_cap" inputmode="numeric" label="Căn cứ giới hạn nợ gốc riêng của đơn (đ)"/><flux:textarea wire:model.live="form.legacy_evidence_note" label="Căn cứ nối đơn cũ với nợ đầu" rows="3"/>@else<p>Chưa có chứng từ nợ đầu phù hợp để giảm nợ. Trường hợp chỉ hoàn phần đã thanh toán vẫn cần ghi căn cứ đối chiếu rõ ràng.</p>@endif</div> @endif
        </div>
        <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" wire:click="refreshSource">Đọc lại nguồn và ca, giữ nội dung</flux:button><flux:button class="crm-wrap-button" wire:click="review" variant="primary" dusk="return-resolution-preview">Xem trước quyết định</flux:button></div>
    @endif
    @if(isset($preview['decision']))<section class="crm-notice space-y-3" dusk="return-resolution-preview-result" data-tone="warning"><h2 class="font-semibold">Quyết định sẽ ghi</h2><p>Hoàn: <strong>{{ $preview['decision']['refund_amount'] }} đ</strong> · Giảm nợ: <strong>{{ $preview['decision']['debt_cancel_amount'] }} đ</strong>.</p>
        @if(isset($preview['quantities']))
            <p dusk="return-preview-quantities">Chứng từ này đã nhận lại {{ $preview['quantities']['source_received_qty'] }} kg · Cả đơn đã nhận lại {{ $preview['quantities']['sale_received_qty'] }} kg · Còn có thể nhận trả {{ $preview['quantities']['sale_remaining_returnable_qty'] }} kg.</p>
        @endif
        @if($preview['account'])<p>Nợ của {{ $parties[$preview['account']['customer_id']]['code'] ?? 'khách được phép xem' }} {{ $parties[$preview['account']['customer_id']]['name'] ?? '' }}: {{ $preview['account']['balance'] }} đ → {{ $preview['account']['balance_after'] }} đ.</p> @endif @if($preview['recipient'])@include('livewire.refund-payouts.recipient',['recipient'=>$preview['recipient']]) @endif<p>Chưa chi tiền mặt. Khi có nghĩa vụ hoàn, thu ngân cần lưu lần chi trước khi giao tiền.</p></section> @endif
    @include('livewire.refund-payouts.command-confirmation',['confirmationTitle'=>'Xác nhận quyết định tài chính đã đối chiếu','confirmationLabel'=>'Duyệt giảm nợ và nghĩa vụ hoàn'])
</x-crm.financial-command>
