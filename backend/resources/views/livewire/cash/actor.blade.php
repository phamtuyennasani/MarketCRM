@if($id)
<span class="crm-document-reference">{{ $actors[$id] ?? 'Nhân sự đã ghi nhận' }}</span><span class="block break-all text-xs text-zinc-500">{{ $id }}</span>
@else
<span>Chưa ghi nhận</span>
@endif
