<div class="min-w-0 w-full space-y-6" dusk="audit-page">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><p class="mb-2 text-sm text-zinc-500">Quản trị trong phạm vi được cấp quyền</p><h1 class="text-2xl font-semibold">Nhật ký thao tác</h1><p class="mt-2 text-sm text-zinc-500">Dấu vết người thao tác, điểm bán, nguồn và mã yêu cầu.</p></div></header>
    @if($entry)
        <section class="crm-section crm-document-reference space-y-4">
            <h2 class="font-semibold">{{ $entry->getAttribute('operation') }} · {{ $entry->getAttribute('action') }}</h2>
            <p class="text-sm">{{ $entry->getAttribute('recorded_at')->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s.u') }} · Người: {{ $entry->getAttribute('actor_user_id') }} · Điểm: {{ $siteCodes[$entry->getAttribute('site_id')] ?? 'Toàn hệ thống' }}</p>
            <p class="break-all text-sm">Nguồn: {{ $entry->getAttribute('document_id') ?? 'Không có' }} · Yêu cầu: {{ $entry->getAttribute('request_key') }}</p>
            <div class="grid gap-4 lg:grid-cols-2">@foreach(['before_data'=>'Trước thao tác','after_data'=>'Sau thao tác'] as $field=>$label)<div class="min-w-0"><h3 class="mb-2 text-sm font-medium">{{ $label }}</h3><pre class="crm-audit-json">{{ json_encode($entry->getAttribute($field), JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}</pre></div>@endforeach</div>
        </section>
    @endif
    <form wire:submit="applyFilters" class="crm-section grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        <x-crm.site-filter :sites="$sites" wire:model="siteId" />
        <flux:input wire:model="operation" label="Nghiệp vụ (operation)" dusk="audit-operation" />
        <flux:input wire:model="actorId" label="Mã người thao tác" />
        <flux:input wire:model="documentId" label="Mã chứng từ nguồn" />
        <flux:input wire:model="requestKey" label="Mã yêu cầu" />
        <flux:button class="crm-wrap-button" type="submit" variant="primary" dusk="audit-filter">Lọc nhật ký</flux:button>
    </form>
    <x-crm.table label="Nhật ký thao tác"><thead><tr><th>Thời điểm</th><th>Nghiệp vụ / thao tác</th><th>Người / điểm</th><th>Nguồn / mã yêu cầu</th></tr></thead><tbody>
        @forelse($rows as $row)
            <tr><td class="whitespace-nowrap">{{ $row->getAttribute('recorded_at')->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s.u') }}</td><td><a class="underline" href="{{ route('crm.audit.show', $row->getKey()) }}" wire:navigate>{{ $row->getAttribute('operation') }}</a><p class="mt-1 text-xs text-zinc-500">{{ $row->getAttribute('action') }}</p></td><td><p>{{ $row->getAttribute('actor_user_id') }}</p><p class="mt-1 text-xs text-zinc-500">{{ $siteCodes[$row->getAttribute('site_id')] ?? 'Toàn hệ thống' }}</p></td><td class="max-w-72 break-all"><p>{{ $row->getAttribute('document_id') }}</p><p class="mt-1 text-xs text-zinc-500">{{ $row->getAttribute('request_key') }}</p></td></tr>
        @empty
            <tr><td colspan="4" class="text-center text-zinc-500">Không có nhật ký trong bộ lọc và phạm vi quyền hiện tại.</td></tr>
        @endforelse
    </tbody></x-crm.table>
    {{ $rows->links() }}
</div>
