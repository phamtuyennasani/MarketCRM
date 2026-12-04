@php($labels = ['purchase' => 'Nhập hàng', 'transfer' => 'Điều chuyển', 'cost' => 'Giá nhập', 'stocktake' => 'Kiểm kê', 'shift' => 'Kỳ ca', 'finance' => 'Tiền và công nợ', 'cash_handover' => 'Bàn giao quỹ'])
<div class="min-w-0 w-full space-y-6" dusk="notification-preferences">
    <x-crm.page-header title="Tùy chọn thông báo" description="Tùy chọn push được lưu cho tài khoản trên mọi thiết bị. Tắt push không xóa hộp thư hoặc thay đổi quyền truy cập." />
    @if($notice)<p role="status" class="crm-notice" data-tone="success">{{ $notice }}</p>@endif
    <form wire:submit="save" class="crm-section crm-form-width space-y-5">
        @foreach($preferences as $category => $enabled)<label class="crm-preference-row"><span>{{ $labels[$category] ?? $category }}</span><input type="checkbox" wire:model="preferences.{{ $category }}" class="size-5" aria-label="Nhận push {{ $labels[$category] ?? $category }}"></label>@endforeach
        @if($errors->any())<p role="alert" class="crm-notice" data-tone="danger">Tùy chọn chưa được lưu. Vui lòng tải lại danh sách nhóm hợp lệ.</p>@endif
        <div class="crm-form-actions"><flux:button type="submit" variant="primary" wire:loading.attr="disabled" dusk="preferences-save">Lưu tùy chọn</flux:button><a href="{{ route('crm.notifications.index') }}" wire:navigate class="text-sm underline underline-offset-4">Trở lại hộp thư</a></div>
    </form>
</div>
