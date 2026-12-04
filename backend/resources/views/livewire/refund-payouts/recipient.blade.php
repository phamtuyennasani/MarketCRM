@if(isset($recipient['customer']['name']))
    <p class="crm-document-reference">Người nhận: <strong>{{ $recipient['customer']['code'] }} · {{ $recipient['customer']['name'] }}</strong></p>
@elseif(isset($parties[$recipient['customer_id']??'']))
    <p class="crm-document-reference">Người nhận: <strong>{{ $parties[$recipient['customer_id']]['code'] }} · {{ $parties[$recipient['customer_id']]['name'] }}</strong></p>
@elseif(isset($recipient['recipient_reference']))
    <p class="crm-document-reference">Người nhận đã xác minh: <strong>{{ $recipient['recipient_reference'] }}</strong></p>
@else
    <p class="crm-document-reference">Thông tin người nhận được ẩn theo quyền xem khách.</p>
@endif
