@props(['sites', 'action' => null])

<section class="crm-section space-y-4" dusk="command-site-picker">
    <div><h2 class="font-semibold">Chọn sạp cho thao tác này</h2><p class="mt-2 text-sm text-zinc-500">Lựa chọn chỉ áp dụng cho chứng từ đang tạo. Các màn thống kê vẫn xem tổng và lọc sạp riêng.</p></div>
    <form method="GET" action="{{ $action ?? url()->current() }}" class="flex flex-wrap items-end gap-3">
        <label class="min-w-0 flex-1 text-sm">Sạp<select name="site_id" required dusk="command-site-select" class="mt-2 block w-full border px-3 py-2"><option value="">Chọn sạp</option>@foreach($sites as $site)<option value="{{ $site->id }}">{{ $site->code }} · {{ $site->name }}</option>@endforeach</select></label>
        <flux:button type="submit" variant="primary" dusk="command-site-confirm">Tiếp tục</flux:button>
    </form>
</section>
