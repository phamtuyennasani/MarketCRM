<section class="min-w-0 w-full space-y-6" dusk="catalog-form">
    <x-crm.page-header :title="($id ? 'Sửa' : 'Tạo').' '.$kind->label()" description="Mã là duy nhất. Danh mục ngừng sử dụng vẫn giữ nguyên lịch sử.">
        <x-slot:context>@if($commandSiteId && ($commandSite = $creationSites->firstWhere('id', $commandSiteId))){{ $commandSite->code }} · {{ $commandSite->name }}@endif</x-slot:context>
    </x-crm.page-header>
    @if (session('catalog_message'))<x-crm.notice tone="success">{{ session('catalog_message') }}</x-crm.notice>@endif
    @error('form')<x-crm.notice tone="danger">{{ $message }}</x-crm.notice>@enderror
    @if ($conflict)
        <x-crm.notice tone="warning" class="space-y-3">
            <p>Dữ liệu hiện tại: {{ $conflict['code'] }} — {{ $conflict['name'] }}, phiên bản {{ $conflict['version'] }}.</p>
            <flux:button wire:click="reloadEntry" variant="outline">Đọc lại dữ liệu hiện tại</flux:button>
        </x-crm.notice>
    @endif
    @if ($duplicateWarning)
        <x-crm.notice tone="warning" class="space-y-3" role="alert">
            <p>Số điện thoại đã được dùng. Kiểm tra các hồ sơ trước khi tạo hồ sơ riêng.</p>
            @foreach ($duplicates as $duplicate)<p class="text-sm">{{ $duplicate['code'] }} — {{ $duplicate['name'] }} · {{ $duplicate['phone'] }}{{ $duplicate['is_active'] ? '' : ' (ngừng sử dụng)' }}</p>@endforeach
            <flux:button wire:click="confirmDuplicateAndSave" dusk="catalog-confirm-duplicate" wire:loading.attr="disabled" variant="outline">Xác nhận lưu hồ sơ riêng</flux:button>
        </x-crm.notice>
    @endif
    @if($waitingForSite)
        <x-crm.command-site-picker :sites="$creationSites" />
    @else
    <form wire:submit="save" class="crm-section crm-form-width space-y-5">
        <fieldset @disabled($pending) class="space-y-5">
            <div class="grid gap-5 sm:grid-cols-2">
                <div><flux:input wire:model="data.code" dusk="catalog-code" label="Mã" required maxlength="40" />@error('code')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
                <div><flux:input wire:model="data.name" dusk="catalog-name" label="Tên" required maxlength="200" />@error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
            </div>
            @if ($kind->value === 'products')
                <div><flux:input wire:model="data.category" label="Nhóm sản phẩm" maxlength="100" />@error('category')<p class="text-sm text-red-600">{{ $message }}</p>@enderror</div>
                <p class="text-sm text-zinc-500">Đơn vị: kg tịnh.</p>
                @if ($data['image_attachment_id'])<img src="{{ route('crm.attachments.show', ['attachment' => $data['image_attachment_id']]) }}" alt="Ảnh sản phẩm hiện tại" class="size-28 rounded-lg object-cover" />@endif
                <div><label for="catalog-photo" class="mb-2 block text-sm font-medium">Ảnh sản phẩm (JPG, PNG, WebP; tối đa 3 MB)</label><input id="catalog-photo" type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm" />@error('photo')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror @error('image_attachment_id')<p class="text-sm text-red-600">{{ $message }}</p>@enderror</div>
                <p wire:loading wire:target="photo" class="text-sm text-zinc-500">Đang tải ảnh…</p>
            @endif
            @if (in_array($kind->value, ['suppliers', 'customers']))
                <div class="grid gap-5 sm:grid-cols-2">
                    <div><flux:input wire:model="data.phone" dusk="catalog-phone" label="Điện thoại" maxlength="32" />@error('phone')<p class="text-sm text-red-600">{{ $message }}</p>@enderror</div>
                    @if ($kind->value === 'suppliers')<div><flux:input wire:model="data.contact" label="Người liên hệ" maxlength="200" />@error('contact')<p class="text-sm text-red-600">{{ $message }}</p>@enderror</div>@endif
                </div>
                <div><flux:input wire:model="data.address" label="Địa chỉ" maxlength="500" />@error('address')<p class="text-sm text-red-600">{{ $message }}</p>@enderror</div>
                <div><flux:textarea wire:model="data.notes" label="Ghi chú" rows="3" maxlength="5000" />@error('notes')<p class="text-sm text-red-600">{{ $message }}</p>@enderror</div>
            @endif
            @if (in_array($kind->value, ['customers', 'reasons']))
                <div><flux:select wire:model="data.type" label="Loại">
                    @if ($kind->value === 'customers')<option value="WHOLESALE">Khách sỉ</option><option value="RETAIL">Khách lẻ</option>@else<option value="WASTE">Hao hụt</option><option value="ADJUSTMENT">Điều chỉnh</option>@endif
                </flux:select>@error('type')<p class="text-sm text-red-600">{{ $message }}</p>@enderror</div>
            @endif
            <flux:checkbox wire:model="data.is_active" dusk="catalog-active" label="Đang sử dụng" description="Bỏ chọn để ngừng dùng. Hồ sơ và lịch sử vẫn được giữ lại." />
            @error('is_active')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            @error('version')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
        </fieldset>
        <x-crm.form-actions>
            <flux:button type="submit" dusk="catalog-save" variant="primary" wire:loading.attr="disabled" wire:target="save,confirmDuplicateAndSave,photo">{{ $pending ? 'Tra lại cùng yêu cầu' : 'Lưu danh mục' }}</flux:button>
            <flux:button :href="route('crm.'.$kind->value.'.index')" variant="ghost" wire:navigate>Về danh sách</flux:button>
            <span wire:loading wire:target="save,confirmDuplicateAndSave" role="status" class="self-center text-sm text-zinc-500">Đang lưu…</span>
        </x-crm.form-actions>
    </form>
    @endif
</section>
