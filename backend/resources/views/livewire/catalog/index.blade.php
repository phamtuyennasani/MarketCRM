<section class="min-w-0 w-full space-y-6" dusk="catalog-index">
    <header class="flex flex-wrap items-start justify-between gap-4 border-b border-zinc-200 pb-6 dark:border-zinc-800">
        <div>
            <flux:heading size="xl" level="1">{{ $kind->label() }}</flux:heading>
            <flux:text class="mt-2">Danh mục chung toàn hệ thống. Ngừng sử dụng để giữ nguyên lịch sử.</flux:text>
        </div>
        @if ($canCreate)
            <flux:button :href="route('crm.'.$kind->value.'.create')" variant="primary" icon="plus" wire:navigate>Tạo mới</flux:button>
        @endif
    </header>
    @if (session('catalog_message'))
        <p role="status" class="rounded-lg bg-green-50 p-4 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">{{ session('catalog_message') }}</p>
    @endif
    @include('livewire.catalog.site-filter')
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <flux:input wire:model.live.debounce.300ms="search" label="Tìm kiếm" placeholder="Mã, tên hoặc điện thoại" icon="magnifying-glass" />
        <flux:select wire:model.live="active" label="Trạng thái">
            <option value="all">Tất cả</option><option value="1">Đang sử dụng</option><option value="0">Ngừng sử dụng</option>
        </flux:select>
        @if ($kind->value === 'products')
            <flux:input wire:model.live.debounce.300ms="category" label="Nhóm sản phẩm" placeholder="Lọc theo nhóm" />
        @endif
        @if (in_array($kind->value, ['customers', 'reasons']))
            <flux:select wire:model.live="type" label="Loại">
                <option value="">Tất cả</option>
                @if ($kind->value === 'customers')
                    <option value="WHOLESALE">Khách sỉ</option><option value="RETAIL">Khách lẻ</option>
                @else
                    <option value="WASTE">Hao hụt</option><option value="ADJUSTMENT">Điều chỉnh</option>
                @endif
            </flux:select>
        @endif
    </div>
    <p wire:loading.delay role="status" class="text-sm text-zinc-500">Đang tải danh mục…</p>
    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-800">
        <table class="w-full text-left text-sm">
            <thead class="bg-zinc-50 text-zinc-600 dark:bg-zinc-900 dark:text-zinc-300"><tr>
                <th class="px-4 py-3 font-medium">Mã</th><th class="px-4 py-3 font-medium">Tên</th>
                <th class="px-4 py-3 font-medium">{{ in_array($kind->value, ['suppliers', 'customers']) ? 'Điện thoại' : ($kind->value === 'products' ? 'Nhóm / đơn vị' : 'Loại') }}</th>
                <th class="px-4 py-3 font-medium">Trạng thái</th><th class="px-4 py-3"><span class="sr-only">Thao tác</span></th>
            </tr></thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @forelse ($rows as $entry)
                    <tr wire:key="{{ $entry['id'] }}">
                        <td class="whitespace-nowrap px-4 py-4 font-mono">{{ $entry['code'] }}</td>
                        <td class="px-4 py-4"><a class="font-medium underline underline-offset-4" href="{{ route('crm.'.$kind->value.'.show', array_filter(['id' => $entry['id'], 'site_id' => $siteFilter])) }}" wire:navigate>{{ $entry['name'] }}</a></td>
                        <td class="px-4 py-4">@if (in_array($kind->value, ['suppliers', 'customers'])){{ $entry['phone'] ?: '—' }}@elseif ($kind->value === 'products'){{ $entry['category'] ?: 'Chưa phân nhóm' }} / kg tịnh @else{{ $entry['type'] === 'WASTE' ? 'Hao hụt' : 'Điều chỉnh' }}@endif</td>
                        <td class="whitespace-nowrap px-4 py-4"><flux:badge :color="$entry['is_active'] ? 'green' : 'zinc'" size="sm">{{ $entry['is_active'] ? 'Đang sử dụng' : 'Ngừng sử dụng' }}</flux:badge></td>
                        <td class="px-4 py-4 text-right">@if ($canManage)<flux:button :href="route('crm.'.$kind->value.'.edit', ['id' => $entry['id']])" dusk="catalog-edit" size="sm" variant="ghost" wire:navigate>Sửa / ngừng dùng</flux:button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-6 py-14 text-center text-zinc-500">Không có danh mục phù hợp. Hãy đổi bộ lọc{{ $canCreate ? ' hoặc tạo mới' : '' }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $rows->links() }}
</section>
