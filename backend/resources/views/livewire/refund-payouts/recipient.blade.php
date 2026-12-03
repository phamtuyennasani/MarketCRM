@if(isset($recipient['customer']['name']))
    <p>Người nhận: <strong>{{ $recipient['customer']['code'] }} · {{ $recipient['customer']['name'] }}</strong></p>
@elseif(isset($parties[$recipient['customer_id']??'']))
    <p>Người nhận: <strong>{{ $parties[$recipient['customer_id']]['code'] }} · {{ $parties[$recipient['customer_id']]['name'] }}</strong></p>
@elseif(isset($recipient['recipient_reference']))
    <p>Người nhận đã xác minh: <strong>{{ $recipient['recipient_reference'] }}</strong></p>
@else
    <p>Thông tin người nhận được ẩn theo quyền xem khách.</p>
@endif
