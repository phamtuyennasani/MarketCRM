@php($labels = ['sites' => 'Điểm bán', 'users' => 'Người dùng', 'roles' => 'Vai trò và quyền'])
<div class="min-w-0 w-full space-y-6" dusk="identity-{{ $kind }}">
    <x-crm.page-header :title="$labels[$kind]" :description="$kind === 'users' ? 'Quản lý tài khoản được cấp quyền truy cập, vai trò và trạng thái hoạt động.' : ($kind === 'roles' ? 'Cấp quyền theo từng hành động. Quyền thao tác tại điểm vẫn cần được phân công.' : 'Quản lý điểm bán và trạng thái hoạt động; tồn đầu và kỳ ca được quản lý riêng.')">
        <x-slot:context>Cấu hình hệ thống</x-slot:context>
        <x-slot:actions><flux:button variant="primary" wire:click="create" dusk="identity-create">Tạo mới</flux:button></x-slot:actions>
    </x-crm.page-header>
    @if($notice)<x-crm.notice tone="success">{{ $notice }}</x-crm.notice>@endif
    @if($failure)<x-crm.notice tone="danger">{{ $failure }} Nội dung nhập vẫn được giữ để kiểm tra lại.</x-crm.notice>@endif
    <div class="crm-identity-workspace {{ $formOpen ? 'has-editor' : '' }}">
        @if($formOpen)
            <form wire:submit="save" class="crm-section crm-identity-editor space-y-4" dusk="identity-form">
                <h2 class="text-lg font-semibold">{{ $editingId ? 'Chỉnh sửa' : 'Tạo mới' }} {{ mb_strtolower($labels[$kind]) }}</h2>
                @if($errors->any())<x-crm.notice tone="danger" tabindex="-1">Dữ liệu chưa được lưu. Kiểm tra các trường được đánh dấu.</x-crm.notice>@endif
                @if($kind !== 'users')<flux:input wire:model="form.code" label="Mã duy nhất" required dusk="identity-code"/>@endif
                <flux:input wire:model="form.name" label="Tên" required dusk="identity-name"/>
                @if($kind === 'users')
                    <flux:input wire:model="form.username" label="Tên đăng nhập" maxlength="64" required autocomplete="off" dusk="identity-username"/>
                    <p class="text-xs text-zinc-500">Bắt đầu bằng chữ hoặc số; có thể dùng dấu chấm, gạch dưới và gạch ngang. Không phân biệt hoa thường.</p>
                    <flux:input wire:model="form.email" type="email" label="Email liên hệ" required dusk="identity-email"/>
                    <flux:input wire:model="form.password" type="password" :label="$editingId ? 'Mật khẩu mới (để trống nếu giữ nguyên)' : 'Mật khẩu'" autocomplete="new-password" dusk="identity-password"/>
                    <fieldset class="space-y-2"><legend class="mb-2 text-sm font-medium">Vai trò</legend>
                        @foreach($roles as $role)<label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="form.role_ids" value="{{ $role->id }}">{{ $role->name }}</label>@endforeach
                        @error('form.role_ids')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                    </fieldset>
                    <fieldset class="space-y-2"><legend class="mb-2 text-sm font-medium">Điểm được phép làm việc</legend>
                        @foreach($sites as $site)<label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="form.site_ids" value="{{ $site->id }}">{{ $site->code }} · {{ $site->name }}{{ $site->is_active ? '' : ' (ngừng dùng)' }}</label>@endforeach
                        @error('form.site_ids')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                    </fieldset>
                @elseif($kind === 'roles')
                    <fieldset class="max-h-96 space-y-2 overflow-y-auto"><legend class="mb-2 text-sm font-medium">Quyền theo hành động</legend>
                        @foreach($permissions as $permission)<label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model="form.permission_ids" value="{{ $permission->id }}" class="mt-1"><span>{{ $permission->name }}<span class="block text-xs text-zinc-500">{{ $permission->code }}</span></span></label>@endforeach
                        @error('form.permission_ids')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                    </fieldset>
                @else
                    <flux:textarea wire:model="form.location_note" label="Vị trí trong chợ" rows="3"/>
                @endif
                @if($kind !== 'roles')<label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="form.is_active">{{ $kind === 'users' ? 'Cho phép đăng nhập' : 'Đang hoạt động' }}</label>@endif
                @if($editingId)<p class="text-xs text-zinc-500">Phiên bản đang sửa: {{ $form['version'] ?? '' }}. Quyền bị thu hồi có hiệu lực trên máy chủ.</p>@endif
                <x-crm.form-actions><flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save" dusk="identity-save">Lưu thay đổi</flux:button><flux:button type="button" wire:click="cancel" wire:loading.attr="disabled">Đóng</flux:button></x-crm.form-actions>
                <p wire:loading wire:target="save" role="status" class="text-sm text-zinc-500">Đang lưu, vui lòng chờ kết quả...</p>
            </form>
        @endif
        <section class="crm-identity-list min-w-0 space-y-4">
            <div class="crm-filter-bar">
                <label class="min-w-52 flex-1 text-sm">Tìm tên hoặc mã
                    <input type="search" wire:model.live.debounce.300ms="search" dusk="identity-search" class="mt-1 w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700" placeholder="Nhập để tìm...">
                </label>
                @if($kind !== 'roles')
                    <label class="text-sm">Trạng thái
                        <select wire:model.live="activeFilter" class="mt-1 block w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Tất cả</option><option value="1">Hoạt động</option><option value="0">Ngừng dùng</option></select>
                    </label>
                @endif
            </div>
            <x-crm.table :label="'Danh sách '.mb_strtolower($labels[$kind])">
                    <thead><tr><th>{{ $kind === 'users' ? 'Tài khoản' : 'Mã / tên' }}</th><th>{{ $kind === 'users' ? 'Vai trò / điểm bán' : ($kind === 'roles' ? 'Quyền được cấp' : 'Trạng thái') }}</th><th><span class="sr-only">Thao tác</span></th></tr></thead>
                    <tbody>
                    @forelse($records as $record)
                        <tr wire:key="identity-{{ $record->id }}"><td><strong class="font-medium">{{ $record->name }}</strong><div class="mt-1 text-xs text-zinc-500">{{ $kind === 'users' ? $record->username : $record->code }}</div>@if($kind === 'users')<div class="mt-1 text-xs text-zinc-500">{{ $record->email }}</div>@endif</td>
                            <td>
                                @if($kind === 'users')
                                    <div>{{ $record->roles->pluck('name')->join(', ') ?: 'Chưa có vai trò' }}</div><div class="mt-1 text-xs text-zinc-500">{{ $record->sites->pluck('code')->join(', ') ?: 'Chưa phân công điểm' }}</div><div class="mt-2"><x-crm.status-badge :tone="$record->is_active ? 'success' : 'neutral'">{{ $record->is_active ? 'Hoạt động' : 'Đã khóa' }}</x-crm.status-badge></div>
                                @elseif($kind === 'roles')
                                    {{ $record->permissions->count() }} quyền
                                @else
                                    <x-crm.status-badge :tone="$record->is_active ? 'success' : 'neutral'">{{ $record->is_active ? 'Hoạt động' : 'Ngừng dùng' }}</x-crm.status-badge><div class="mt-1 text-xs text-zinc-500">{{ $record->opening_status === 'READY_TO_OPERATE' ? 'Sẵn sàng vận hành' : 'Chưa hoàn tất tồn đầu' }}</div>
                                @endif
                            </td><td class="text-right"><button type="button" wire:click="edit('{{ $record->id }}')" dusk="identity-edit-{{ $record->id }}" class="font-medium underline underline-offset-4">Chỉnh sửa</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><x-crm.empty-state title="Chưa có dữ liệu phù hợp." description="Thay bộ lọc hoặc tạo mới." /></td></tr>
                    @endforelse
                    </tbody>
            </x-crm.table>
            {{ $records->links() }}
        </section>
    </div>
</div>
