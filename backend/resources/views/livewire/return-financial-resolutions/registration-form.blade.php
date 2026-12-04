<x-crm.financial-command dusk="return-resolution-registration">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Lập hồ sơ tài chính từ chứng từ {{ $sourceKind==='RETURN'?'nhận trả':'đảo đơn' }}</h1><p>Chỉ lập hồ sơ chờ duyệt cho nguồn kho cũ đã ghi. Không ghi lại kho, doanh thu, giảm nợ hoặc chi tiền tại bước này.</p></div></header>
    <p>Giá trị cần xử lý tài chính: <strong>{{ $entry['return_value'] }} đ</strong>.</p>

    @if($result)<flux:button class="crm-wrap-button" :href="route('crm.return-financial-resolutions.show',$result['document_id'])" wire:navigate>Mở hồ sơ đã lập</flux:button>
    @elseif($entry['resolution_id'])<p>Nguồn đã có hồ sơ tài chính.</p><flux:button class="crm-wrap-button" :href="route('crm.return-financial-resolutions.show',$entry['resolution_id'])" wire:navigate>Mở hồ sơ hiện có</flux:button>
    @elseif($entry['permissions']['approve'] && $entry['permissions']['sales_view'])<div class="crm-section crm-form-width space-y-4"><flux:textarea wire:model.live="form.reason" label="Lý do và căn cứ lập hồ sơ từ nguồn cũ" rows="3" dusk="return-registration-reason"/><div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" wire:click="refreshSource">Đọc lại nguồn và ca</flux:button><flux:button class="crm-wrap-button" wire:click="review" variant="primary" dusk="return-registration-review">Đối chiếu trước khi lập hồ sơ</flux:button></div></div> @endif
    @if(isset($preview['registration']))<section class="crm-notice space-y-3" data-tone="warning"><h2 class="font-semibold">Nội dung sẽ ghi</h2><p>Hồ sơ chờ duyệt cho giá trị {{ $preview['registration']['return_value'] }} đ.</p><p class="crm-document-reference whitespace-pre-line">{{ $preview['registration']['reason'] }}</p></section> @endif
    @include('livewire.refund-payouts.command-confirmation',['confirmationTitle'=>'Xác nhận lập hồ sơ chờ duyệt','confirmationLabel'=>'Lưu hồ sơ chờ duyệt'])
</x-crm.financial-command>
