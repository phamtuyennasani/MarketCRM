@php($labels = ['purchase' => 'Nhập hàng', 'transfer' => 'Điều chuyển', 'cost' => 'Giá nhập', 'stocktake' => 'Kiểm kê', 'shift' => 'Kỳ ca', 'finance' => 'Tiền và công nợ', 'cash_handover' => 'Bàn giao quỹ'])
<div class="mx-auto max-w-2xl space-y-6" dusk="notification-preferences">
    <header class="border-b border-zinc-200 pb-5 dark:border-zinc-800"><h1 class="text-2xl font-semibold">Tùy chọn thông báo</h1><p class="mt-3 text-sm text-zinc-500">Tùy chọn push được lưu cho tài khoản trên mọi thiết bị. Tắt push không xóa hộp thư hoặc thay đổi quyền truy cập.</p></header>
    @if($notice)<p role="status" class="text-sm text-emerald-600">{{ $notice }}</p>@endif
    <form wire:submit="save" class="space-y-5">
        @foreach($preferences as $category => $enabled)<label class="flex items-center justify-between gap-4 border-b border-zinc-200 py-3 dark:border-zinc-800"><span>{{ $labels[$category] ?? $category }}</span><input type="checkbox" wire:model="preferences.{{ $category }}" class="size-5" aria-label="Nhận push {{ $labels[$category] ?? $category }}"></label>@endforeach
        @if($errors->any())<p role="alert" class="text-sm text-red-600">Tùy chọn chưa được lưu. Vui lòng tải lại danh sách nhóm hợp lệ.</p>@endif
        <div class="flex items-center gap-4"><flux:button type="submit" variant="primary" wire:loading.attr="disabled" dusk="preferences-save">Lưu tùy chọn</flux:button><a href="{{ route('crm.notifications.index') }}" wire:navigate class="text-sm underline underline-offset-4">Trở lại hộp thư</a></div>
    </form>
</div>
