<div class="mx-auto max-w-3xl space-y-6" dusk="notification-detail">
    <a href="{{ route('crm.notifications.index') }}" wire:navigate class="text-sm underline underline-offset-4">← Hộp thư</a>
    <header class="border-b border-zinc-200 pb-5 dark:border-zinc-800"><p class="mb-2 text-sm text-zinc-500">{{ \Carbon\CarbonImmutable::parse($entry['created_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i') }}</p><h1 class="text-2xl font-semibold">{{ $entry['source']['title'] ?? 'Thông báo công việc' }}</h1></header>
    <p class="whitespace-pre-line">{{ $entry['source']['body'] ?? '' }}</p>
    <p class="text-sm text-zinc-500">{{ $entry['resolved_at'] ? 'Công việc đã được xử lý; chứng từ nguồn thể hiện trạng thái mới nhất.' : 'Kiểm tra điểm bán, kỳ ca và trạng thái nguồn trước khi thực hiện thao tác.' }}</p>
    @php($sourceRoute = $entry['source']['route'] ?? null)
    @if(is_string($sourceRoute) && str_starts_with($sourceRoute, '/crm/'))<a href="{{ $sourceRoute }}" class="inline-flex rounded-md border border-zinc-300 px-4 py-2 text-sm font-medium dark:border-zinc-700">Mở chứng từ nguồn</a>@endif
</div>
