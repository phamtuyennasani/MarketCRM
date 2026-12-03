<section class="min-w-0 w-full space-y-6" dusk="catalog-show">
    <header class="flex flex-wrap items-start justify-between gap-4 border-b border-zinc-200 pb-6 dark:border-zinc-800">
        <div><p class="mb-2 font-mono text-sm text-zinc-500">{{ $entry['code'] }}</p><flux:heading size="xl" level="1">{{ $entry['name'] }}</flux:heading><flux:badge :color="$entry['is_active'] ? 'green' : 'zinc'" class="mt-3">{{ $entry['is_active'] ? 'Đang sử dụng' : 'Ngừng sử dụng' }}</flux:badge></div>
        @if ($canManage)<flux:button :href="route('crm.'.$kind->value.'.edit', ['id' => $entry['id']])" dusk="catalog-edit" variant="primary" wire:navigate>Sửa / ngừng dùng</flux:button>@endif
    </header>
    @if (session('catalog_message'))<p role="status" class="rounded-lg bg-green-50 p-4 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">{{ session('catalog_message') }}</p>@endif
    @if ($kind->value === 'products' && $entry['image_attachment_id'])<img src="{{ route('crm.attachments.show', array_filter(['attachment' => $entry['image_attachment_id'], 'site_id' => $readSiteId])) }}" alt="{{ $entry['name'] }}" class="size-48 rounded-xl object-cover" />@endif
    @include('livewire.catalog.site-filter')
    <dl class="grid gap-6 sm:grid-cols-2">
        @foreach (['category' => 'Nhóm sản phẩm', 'phone' => 'Điện thoại', 'address' => 'Địa chỉ', 'contact' => 'Người liên hệ', 'notes' => 'Ghi chú'] as $field => $label)
            @if (array_key_exists($field, $entry))<div><dt class="text-sm text-zinc-500">{{ $label }}</dt><dd class="mt-1 whitespace-pre-wrap">{{ $entry[$field] ?: '—' }}</dd></div>@endif
        @endforeach
        @if ($kind->value === 'products')<div><dt class="text-sm text-zinc-500">Đơn vị</dt><dd class="mt-1">kg tịnh</dd></div>@endif
        @if (isset($entry['type']))<div><dt class="text-sm text-zinc-500">Loại</dt><dd class="mt-1">{{ match($entry['type']) { 'WHOLESALE' => 'Khách sỉ', 'RETAIL' => 'Khách lẻ', 'WASTE' => 'Hao hụt', 'ADJUSTMENT' => 'Điều chỉnh' } }}</dd></div>@endif
        <div><dt class="text-sm text-zinc-500">Phiên bản</dt><dd class="mt-1">{{ $entry['version'] }}</dd></div>
        <div><dt class="text-sm text-zinc-500">Cập nhật</dt><dd class="mt-1">{{ $entry['updated_at'] ? \Carbon\CarbonImmutable::parse($entry['updated_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s') : '—' }}</dd></div>
    </dl>
    @if($kind->value === 'customers')
        @include('livewire.reports.payments.customer-links', ['financialCustomerId'=>$entry['id']])
    @endif
    <flux:button :href="route('crm.'.$kind->value.'.index', array_filter(['site_id' => $siteFilter]))" variant="outline" wire:navigate>Về danh sách {{ $kind->label() }}</flux:button>
</section>
