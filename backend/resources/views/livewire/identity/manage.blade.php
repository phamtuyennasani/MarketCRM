@php($labels = ['sites' => 'Điểm bán', 'users' => 'Người dùng', 'roles' => 'Vai trò và quyền'])
<div class="min-w-0 w-full space-y-6" dusk="identity-{{ $kind }}">
    <header class="flex flex-wrap items-start justify-between gap-4 border-b border-zinc-200 pb-6 dark:border-zinc-800">
        <div>
            <p class="mb-2 text-sm text-zinc-500">Cấu hình hệ thống</p>
            <h1 class="text-2xl font-semibold">{{ $labels[$kind] }}</h1>
            <p class="mt-2 text-sm text-zinc-500">{{ $kind === 'users' ? 'Mỗi nhân viên dùng tài khoản riêng và chỉ làm việc tại điểm được phân công.' : ($kind === 'roles' ? 'Cấp quyền theo từng hành động. Quyền thao tác tại điểm vẫn cần được phân công.' : 'Quản lý điểm bán và trạng thái hoạt động; tồn đầu và kỳ ca được quản lý riêng.') }}</p>
        </div>
        <flux:button variant="primary" wire:click="create" dusk="identity-create">Tạo mới</flux:button>
    </header>
    @if($notice)<div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-100">{{ $notice }}</div>@endif
    @if($failure)<div role="alert" class="rounded-lg border border-red-300 p-3 text-sm text-red-600">{{ $failure }} Nội dung nhập vẫn được giữ để kiểm tra lại.</div>@endif
    <div class="grid items-start gap-6 {{ $formOpen ? 'xl:grid-cols-[minmax(0,1fr)_26rem]' : '' }}">
        <section class="min-w-0 space-y-4">
            <div class="flex flex-wrap gap-3">
                <label class="min-w-52 flex-1 text-sm">Tìm tên hoặc mã
                    <input type="search" wire:model.live.debounce.300ms="search" dusk="identity-search" class="mt-1 w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700" placeholder="Nhập để tìm...">
                </label>
                @if($kind !== 'roles')
                    <label class="text-sm">Trạng thái
                        <select wire:model.live="activeFilter" class="mt-1 block rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Tất cả</option><option value="1">Hoạt động</option><option value="0">Ngừng dùng</option></select>
                    </label>
                @endif
            </div>
            <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-800">
                <table class="w-full text-left text-sm">
                    <thead class="bg-zinc-50 text-zinc-500 dark:bg-zinc-950"><tr><th class="p-3">{{ $kind === 'users' ? 'Tài khoản' : 'Mã / tên' }}</th><th class="p-3">{{ $kind === 'users' ? 'Vai trò / điểm bán' : ($kind === 'roles' ? 'Quyền được cấp' : 'Trạng thái') }}</th><th class="p-3"><span class="sr-only">Thao tác</span></th></tr></thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse($records as $record)
                        <tr wire:key="identity-{{ $record->id }}"><td class="p-3"><strong class="font-medium">{{ $record->name }}</strong><div class="mt-1 text-xs text-zinc-500">{{ $kind === 'users' ? $record->username : $record->code }}</div>@if($kind === 'users')<div class="mt-1 text-xs text-zinc-500">{{ $record->email }}</div>@endif</td>
                            <td class="p-3">
                                @if($kind === 'users')
                                    <div>{{ $record->roles->pluck('name')->join(', ') ?: 'Chưa có vai trò' }}</div><div class="mt-1 text-xs text-zinc-500">{{ $record->sites->pluck('code')->join(', ') ?: 'Chưa phân công điểm' }} · {{ $record->is_active ? 'Hoạt động' : 'Đã khóa' }}</div>
                                @elseif($kind === 'roles')
                                    {{ $record->permissions->count() }} quyền
                                @else
                                    {{ $record->is_active ? 'Hoạt động' : 'Ngừng dùng' }}<div class="mt-1 text-xs text-zinc-500">{{ $record->opening_status === 'READY_TO_OPERATE' ? 'Sẵn sàng vận hành' : 'Chưa hoàn tất tồn đầu' }}</div>
                                @endif
                            </td><td class="p-3 text-right"><button type="button" wire:click="edit('{{ $record->id }}')" dusk="identity-edit-{{ $record->id }}" class="font-medium underline underline-offset-4">Chỉnh sửa</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="p-10 text-center text-zinc-500">Chưa có dữ liệu phù hợp. Thay bộ lọc hoặc tạo mới.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $records->links() }}
        </section>
        @if($formOpen)
            <form wire:submit="save" class="space-y-4 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800" dusk="identity-form">
                <h2 class="text-lg font-semibold">{{ $editingId ? 'Chỉnh sửa' : 'Tạo mới' }} {{ mb_strtolower($labels[$kind]) }}</h2>
                @if($errors->any())<div role="alert" tabindex="-1" class="text-sm text-red-600">Dữ liệu chưa được lưu. Kiểm tra các trường được đánh dấu.</div>@endif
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
                <div class="flex gap-3 border-t border-zinc-200 pt-4 dark:border-zinc-800"><flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save" dusk="identity-save">Lưu thay đổi</flux:button><flux:button type="button" wire:click="cancel" wire:loading.attr="disabled">Đóng</flux:button></div>
                <p wire:loading wire:target="save" role="status" class="text-sm text-zinc-500">Đang lưu, vui lòng chờ kết quả...</p>
            </form>
        @endif
    </div>
</div>
