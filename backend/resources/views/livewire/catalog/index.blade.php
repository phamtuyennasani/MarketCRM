<section class="min-w-0 w-full space-y-6" dusk="catalog-index">
    <x-crm.page-header :title="$kind->label()" description="Danh mục chung toàn hệ thống. Ngừng sử dụng để giữ nguyên lịch sử.">
        <x-slot:actions>
            @if ($canCreate)
                <flux:button :href="route('crm.'.$kind->value.'.create')" variant="primary" icon="plus" wire:navigate>Tạo mới</flux:button>
            @endif
        </x-slot:actions>
    </x-crm.page-header>
    @if (session('catalog_message'))
        <x-crm.notice tone="success">{{ session('catalog_message') }}</x-crm.notice>
    @endif
    @include('livewire.catalog.site-filter')
    <div class="crm-filter-bar">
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
    <x-crm.table label="Danh sách danh mục">
            <thead><tr>
                <th>Mã</th><th>Tên</th>
                <th>{{ in_array($kind->value, ['suppliers', 'customers']) ? 'Điện thoại' : ($kind->value === 'products' ? 'Nhóm / đơn vị' : 'Loại') }}</th>
                <th>Trạng thái</th><th><span class="sr-only">Thao tác</span></th>
            </tr></thead>
            <tbody>
                @forelse ($rows as $entry)
                    <tr wire:key="{{ $entry['id'] }}">
                        <td class="whitespace-nowrap font-mono">{{ $entry['code'] }}</td>
                        <td><a class="font-medium underline underline-offset-4" href="{{ route('crm.'.$kind->value.'.show', array_filter(['id' => $entry['id'], 'site_id' => $siteFilter])) }}" wire:navigate>{{ $entry['name'] }}</a></td>
                        <td>@if (in_array($kind->value, ['suppliers', 'customers'])){{ $entry['phone'] ?: '—' }}@elseif ($kind->value === 'products'){{ $entry['category'] ?: 'Chưa phân nhóm' }} / kg tịnh @else{{ $entry['type'] === 'WASTE' ? 'Hao hụt' : 'Điều chỉnh' }}@endif</td>
                        <td class="whitespace-nowrap"><x-crm.status-badge :tone="$entry['is_active'] ? 'success' : 'neutral'">{{ $entry['is_active'] ? 'Đang sử dụng' : 'Ngừng sử dụng' }}</x-crm.status-badge></td>
                        <td class="text-right">@if ($canManage)<flux:button :href="route('crm.'.$kind->value.'.edit', ['id' => $entry['id']])" dusk="catalog-edit" size="sm" variant="ghost" wire:navigate>Sửa / ngừng dùng</flux:button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-crm.empty-state title="Không có danh mục phù hợp." :description="'Hãy đổi bộ lọc'.($canCreate ? ' hoặc tạo mới' : '').'.'" icon="squares-2x2" /></td></tr>
                @endforelse
            </tbody>
    </x-crm.table>
    {{ $rows->links() }}
</section>
