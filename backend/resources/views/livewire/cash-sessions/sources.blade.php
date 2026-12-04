<x-crm.financial-command class="min-w-0 w-full space-y-6" dusk="cash-sources">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Nguồn tiền quỹ đã nhận</h1><p class="mt-2 text-sm text-zinc-500">Tra cứu số tiền đã thực nhận từ người giao và lần sử dụng vào quỹ.</p></div></header>
    <div class="max-w-sm"><x-crm.site-filter :sites="$sites" wire:model.live="siteFilter" :disabled="$confirmedInput !== []" /></div>
    <p class="text-sm text-zinc-500">Lịch sử nguồn tiền đã xác nhận tại sạp. Xác nhận thực nhận được thực hiện trên ứng dụng Flutter.</p>
    @if($pending && $confirmedInput)
        <flux:button wire:click="lookupResult" wire:loading.attr="disabled">Tra kết quả yêu cầu trước</flux:button>
    @endif
    <x-crm.table label="Quỹ tiền mặt và bàn giao"><thead><tr><th>Mã nguồn</th><th class="crm-numeric">Thực nhận (đ)</th><th>Sử dụng</th><th>Thời điểm xác nhận</th><th>Căn cứ</th></tr></thead><tbody>@forelse($rows as $row)<tr><td>{{ $row['code'] }}<span class="block text-xs text-zinc-500">{{ $siteCodes[$row['site_id']] }}</span></td><td class="crm-numeric font-mono">{{ \App\Support\Display\MoneyFormatter::format($row['confirmed_amount']) }}</td><td>@if($row['use'])<a class="underline" href="{{ route('crm.cash-sessions.show',$row['use']['cash_session_id']) }}" wire:navigate>Đã dùng vào quỹ</a>@else Chưa dùng @endif</td><td>{{ \Carbon\CarbonImmutable::parse($row['confirmed_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s') }}</td><td>{{ $row['evidence_note'] }}</td></tr>@empty<tr><td colspan="5">Chưa có nguồn tiền đã xác nhận.</td></tr>@endforelse</tbody></x-crm.table>
    {{ $rows->links() }}
</x-crm.financial-command>
