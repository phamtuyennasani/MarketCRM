@if($financial)
    <p dusk="sale-return-financial-status">Tài chính: {{ match($financial['effective_financial_status']) {'PENDING_REVIEW'=>'Chờ duyệt đối chiếu','PARTIALLY_PAID'=>'Đã hoàn một phần','SETTLED'=>'Đã xử lý xong',default=>'Đã duyệt, chờ chi hoàn'} }}.</p><a href="{{ route('crm.return-financial-resolutions.show',$financial['id']) }}" wire:navigate class="crm-document-reference underline underline-offset-4">{{ $financial['code'] }} · Xem quyết định và tiến độ chi</a>
@elseif(($entry['financial_permissions']['register']??false))
    <p>Chưa có hồ sơ tài chính liên kết.</p><a href="{{ route($sourceKind==='RETURN'?'crm.return-financial-resolutions.return-register':'crm.return-financial-resolutions.void-register',$sourceId) }}" wire:navigate class="crm-document-reference underline underline-offset-4">Đối chiếu nguồn cũ và lập hồ sơ chờ duyệt</a>
@endif
