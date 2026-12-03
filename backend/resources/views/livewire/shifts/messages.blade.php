@if($notice)<x-crm.notice tone="success">{{ $notice }}</x-crm.notice>@endif
@if($failure)<x-crm.notice tone="danger">{{ $failure }} Dữ liệu và mã yêu cầu vẫn được giữ. Nếu chưa rõ kết quả, thử lại với cùng nội dung.</x-crm.notice>@endif
@if($errors->any())<x-crm.notice tone="danger"><p class="font-medium">Chưa ghi nhận thao tác. Kiểm tra dữ liệu:</p><ul class="mt-2 list-inside list-disc">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></x-crm.notice>@endif
