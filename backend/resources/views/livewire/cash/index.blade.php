<div class="min-w-0 w-full space-y-6" dusk="cash-workflow-index">
    <header class="space-y-2"><h1 class="text-2xl font-semibold">{{ $heading }}</h1><p class="text-sm text-zinc-500">Chứng từ và trạng thái hiện tại tại các sạp thuộc quyền đọc của bạn. Bộ lọc này không thay đổi sạp thao tác.</p></header>
    <x-crm.site-filter :sites="$sites" wire:model.live="siteId" />
    <flux:select wire:model.live="status" label="Trạng thái" class="max-w-sm"><option value="">Tất cả</option>
    @foreach(match($kind) {'counts'=>['DRAFT','SUBMITTED','APPROVED','POSTED','CANCELLED'],'handovers'=>['DRAFT','SENT'],default=>['PENDING_CONFIRMATION','POSTED','CANCELLED']} as $value)
    <option value="{{ $value }}">{{ $value }}</option>
    @endforeach
    </flux:select>
    <div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th class="p-3">Chứng từ / sạp</th><th class="p-3">Trạng thái</th><th class="p-3">Số tiền liên quan</th><th class="p-3"></th></tr></thead><tbody>
    @forelse($rows as $row)
    <tr class="border-t"><td class="p-3">{{ $row['code'] }}<p class="mt-1 text-xs text-zinc-500">{{ $siteLabels[$row['site_id']] }}</p></td><td class="p-3">{{ $row['status'] }}</td><td class="p-3">
        @if($kind==='counts')
        Dự kiến {{ $row['expected_amount'] }} đ · Thực đếm {{ $row['counted_amount'] ?? 'chưa nhập' }}
        @elseif($kind==='movements')
        Dự kiến giao {{ $row['amount'] }} đ · Thực nhận {{ $row['actual_amount'] ?? 'chưa xác nhận' }}
        @elseif(isset($row['counted_amount']))
        Thực đếm {{ $row['counted_amount'] }} đ
        @else
        {{ count($row['lines']) }} phần giao nhận thuộc quyền đọc
        @endif
    </td><td class="p-3"><a class="underline" href="{{ route(match($kind) {'counts'=>'crm.cash-counts.show','handovers'=>'crm.cash-handovers.show',default=>'crm.cash-fund-movements.show'},$row['id']) }}" wire:navigate>Xem chứng từ</a></td></tr>
    @empty
    <tr><td colspan="4" class="p-6">Chưa có chứng từ phù hợp.</td></tr>
    @endforelse
    </tbody></table></div>{{ $rows->links() }}
</div>
