<section class="min-w-0 w-full space-y-6" dusk="catalog-show">
    <x-crm.page-header :title="$entry['name']">
        <x-slot:context><span class="crm-document-reference">{{ $entry['code'] }}</span></x-slot:context>
        <div class="mt-3"><x-crm.status-badge :tone="$entry['is_active'] ? 'success' : 'neutral'">{{ $entry['is_active'] ? 'Đang sử dụng' : 'Ngừng sử dụng' }}</x-crm.status-badge></div>
        <x-slot:actions>
            @if ($canManage)<flux:button :href="route('crm.'.$kind->value.'.edit', ['id' => $entry['id']])" dusk="catalog-edit" variant="primary" wire:navigate>Sửa / ngừng dùng</flux:button>@endif
        </x-slot:actions>
    </x-crm.page-header>
    @if (session('catalog_message'))<x-crm.notice tone="success">{{ session('catalog_message') }}</x-crm.notice>@endif
    @if ($kind->value === 'products' && $entry['image_attachment_id'])<img src="{{ route('crm.attachments.show', array_filter(['attachment' => $entry['image_attachment_id'], 'site_id' => $readSiteId])) }}" alt="{{ $entry['name'] }}" class="size-48 rounded-xl object-cover" />@endif
    @include('livewire.catalog.site-filter')
    <dl class="crm-section crm-record-details grid gap-6 sm:grid-cols-2">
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
