<div class="min-w-0 w-full space-y-6" dusk="cash-workflow-index">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">{{ $heading }}</h1><p class="text-sm text-zinc-500">Chứng từ và trạng thái hiện tại tại các sạp thuộc quyền đọc của bạn. Bộ lọc này không thay đổi sạp thao tác.</p></div></header>
    <div class="crm-filter-bar"><x-crm.site-filter :sites="$sites" wire:model.live="siteId" />
    <flux:select wire:model.live="status" label="Trạng thái" class="max-w-sm"><option value="">Tất cả</option>
    @foreach(match($kind) {'counts'=>['DRAFT','SUBMITTED','APPROVED','POSTED','CANCELLED'],'handovers'=>['DRAFT','SENT'],default=>['PENDING_CONFIRMATION','POSTED','CANCELLED']} as $value)
    <option value="{{ $value }}">{{ ($kind === 'counts' && $value === 'CANCELLED') ? 'Đã hủy kiểm đếm' : \App\Livewire\Reports\Payments\ReportDisplay::label($value) }}</option>
    @endforeach
    </flux:select></div>
    <x-crm.table label="Quỹ tiền mặt và bàn giao"><thead><tr><th>Chứng từ / sạp</th><th>Trạng thái</th><th>Số tiền liên quan</th><th></th></tr></thead><tbody>
    @forelse($rows as $row)
    <tr class="border-t"><td>{{ $row['code'] }}<p class="mt-1 text-xs text-zinc-500">{{ $siteLabels[$row['site_id']] }}</p></td><td>{{ ($kind === 'counts' && $row['status'] === 'CANCELLED') ? 'Đã hủy kiểm đếm' : \App\Livewire\Reports\Payments\ReportDisplay::label($row['status']) }}</td><td>
        @if($kind==='counts')
        Dự kiến {{ \App\Support\Display\MoneyFormatter::currency($row['expected_amount']) }} · Thực đếm {{ \App\Support\Display\MoneyFormatter::currency($row['counted_amount'] ?? null, 'chưa nhập') }}
        @elseif($kind==='movements')
        Dự kiến giao {{ \App\Support\Display\MoneyFormatter::currency($row['amount']) }} · Thực nhận {{ \App\Support\Display\MoneyFormatter::currency($row['actual_amount'] ?? null, 'chưa xác nhận') }}
        @elseif(isset($row['counted_amount']))
        Thực đếm {{ \App\Support\Display\MoneyFormatter::currency($row['counted_amount']) }}
        @else
        {{ count($row['lines']) }} phần giao nhận thuộc quyền đọc
        @endif
    </td><td><a class="underline" href="{{ route(match($kind) {'counts'=>'crm.cash-counts.show','handovers'=>'crm.cash-handovers.show',default=>'crm.cash-fund-movements.show'},$row['id']) }}" wire:navigate>Xem chứng từ</a></td></tr>
    @empty
    <tr><td colspan="4">Chưa có chứng từ phù hợp.</td></tr>
    @endforelse
    </tbody></x-crm.table>{{ $rows->links() }}
</div>
