@php($categoryLabels = ['purchase' => 'Nhập hàng', 'transfer' => 'Điều chuyển', 'cost' => 'Giá nhập', 'stocktake' => 'Kiểm kê', 'shift' => 'Kỳ ca', 'finance' => 'Tiền và công nợ', 'cash_handover' => 'Bàn giao quỹ'])
<div class="mx-auto max-w-5xl space-y-6" dusk="notification-inbox" wire:poll.visible.30s>
    <header class="flex flex-wrap items-start justify-between gap-4 border-b border-zinc-200 pb-6 dark:border-zinc-800">
        <div><p class="mb-2 text-sm text-zinc-500">Công việc cần theo dõi</p><h1 class="text-2xl font-semibold">Hộp thư <span class="ms-2 text-base font-normal text-zinc-500" dusk="unread-count">{{ $listing['unread_count'] }} chưa đọc</span></h1><p class="mt-2 text-sm text-zinc-500">Chỉ hiển thị nội dung bạn còn quyền xem. Đọc thông báo không xác nhận giao dịch.</p></div>
        <a href="{{ route('crm.notification-preferences') }}" wire:navigate class="text-sm underline underline-offset-4">Tùy chọn nhận</a>
    </header>
    @if($notice)<p role="status" class="rounded-lg border border-zinc-200 p-3 text-sm dark:border-zinc-800">{{ $notice }}</p>@endif
    <div class="flex flex-wrap items-end gap-3">
        <label class="text-sm">Nhóm<select wire:model.live="category" class="mt-1 block rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="">Tất cả</option>@foreach(config('notifications.categories', []) as $key => $value)@php($code = is_int($key) ? $value : $key)<option value="{{ $code }}">{{ $categoryLabels[$code] ?? $code }}</option>@endforeach</select></label>
        <label class="text-sm">Điểm bán<select wire:model.live="siteId" class="mt-1 block rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="">Mọi điểm được phép</option>@foreach($sites as $site)<option value="{{ $site->id }}">{{ $site->code }} · {{ $site->name }}</option>@endforeach</select></label>
        <label class="text-sm">Trạng thái<select wire:model.live="read" class="mt-1 block rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700"><option value="">Tất cả</option><option value="unread">Chưa đọc</option><option value="read">Đã đọc</option></select></label>
        <button type="button" wire:click="readAll" wire:loading.attr="disabled" dusk="notifications-read-all" @disabled(!$listing['unread_count']) class="ms-auto rounded-md border border-zinc-300 px-3 py-2 text-sm font-medium disabled:opacity-40 dark:border-zinc-700">Đọc tất cả đến mốc đang xem</button>
    </div>
    <section class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-800" aria-label="Danh sách thông báo">
        @forelse($listing['data'] as $entry)
            <article wire:key="notification-{{ $entry['id'] }}" class="flex flex-wrap items-start gap-4 p-5 {{ $entry['read_at'] ? '' : 'bg-zinc-50 dark:bg-zinc-950' }}" dusk="notification-{{ $entry['id'] }}">
                <div class="min-w-0 flex-1"><p class="mb-2 text-xs text-zinc-500">{{ $categoryLabels[$entry['category']] ?? $entry['category'] }} · {{ \Carbon\CarbonImmutable::parse($entry['created_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i') }} · {{ $entry['read_at'] ? 'Đã đọc' : 'Chưa đọc' }}</p><h2 class="font-semibold"><a href="{{ route('crm.notifications.show', $entry['id']) }}" wire:navigate class="underline-offset-4 hover:underline">{{ $entry['source']['title'] ?? 'Thông báo công việc' }}</a></h2><p class="mt-2 text-sm text-zinc-500">{{ $entry['source']['body'] ?? '' }}</p>@if($entry['resolved_at'])<p class="mt-2 text-xs text-zinc-500">Công việc đã được xử lý. Mở chi tiết để xem trạng thái hiện tại.</p>@endif</div>
                @if(!$entry['read_at'])<button type="button" wire:click="readOne('{{ $entry['id'] }}')" wire:loading.attr="disabled" class="text-sm font-medium underline underline-offset-4">Đánh dấu đã đọc</button>@endif
            </article>
        @empty
            <div class="p-12 text-center"><h2 class="font-medium">Chưa có thông báo phù hợp</h2><p class="mt-3 text-sm text-zinc-500">Thông báo sẽ xuất hiện khi có nghiệp vụ thuộc phạm vi được phân công. Bạn có thể thay bộ lọc để xem lại.</p></div>
        @endforelse
    </section>
    <nav class="flex justify-between text-sm" aria-label="Phân trang hộp thư"><button type="button" wire:click="previous" @disabled(!$previousCursors) class="disabled:opacity-40">← Trang trước</button><button type="button" wire:click="next" @disabled(!$nextCursor) class="disabled:opacity-40">Trang tiếp →</button></nav>
</div>
