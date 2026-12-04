<x-crm.financial-command class="min-w-0 w-full space-y-6" dusk="cash-sources">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Nguồn tiền quỹ đã nhận</h1><p class="mt-2 text-sm text-zinc-500">Xác nhận số tiền đã thực nhận từ người giao. Mỗi nguồn chỉ dùng trọn số tiền một lần.</p></div></header>
    <div class="max-w-sm"><x-crm.site-filter :sites="$sites" wire:model.live="siteFilter" :disabled="$confirmedInput !== []" /></div>
    @if(!$operatingSite && $creationSites->isNotEmpty())
        <x-crm.command-site-picker :sites="$creationSites" />
    @endif

    @if($canConfirm && !$confirmedInput)
        <h2 class="font-semibold">Xác nhận nhận tiền tại {{ $operatingSite->name }}</h2>
        <form wire:submit="review" class="crm-section crm-form-width grid gap-4 sm:grid-cols-2"><flux:input wire:model="form.code" label="Mã biên nhận" required maxlength="64"/><x-crm.money-input wire:model="form.confirmed_amount" label="Thực nhận (đ)" inputmode="numeric" required/><flux:select wire:model="form.giver_id" label="Người giao" required><option value="">Chọn người giao</option>@foreach($givers as $giver)<option value="{{ $giver->id }}">{{ $giver->name }}</option>@endforeach</flux:select><p class="self-end pb-2 text-sm">Người nhận xác nhận: {{ auth()->user()->name }}</p><div class="sm:col-span-2"><flux:textarea wire:model="form.evidence_note" label="Căn cứ nhận tiền" required maxlength="1000"/></div><flux:button class="crm-wrap-button" type="submit" variant="primary">Kiểm tra biên nhận</flux:button></form>
    @endif
    @include('livewire.payments.confirmation')
    <x-crm.table label="Quỹ tiền mặt và bàn giao"><thead><tr><th>Mã nguồn</th><th class="crm-numeric">Thực nhận (đ)</th><th>Sử dụng</th><th>Thời điểm xác nhận</th><th>Căn cứ</th></tr></thead><tbody>@forelse($rows as $row)<tr><td>{{ $row['code'] }}<span class="block text-xs text-zinc-500">{{ $siteCodes[$row['site_id']] }}</span></td><td class="crm-numeric font-mono">{{ \App\Support\Display\MoneyFormatter::format($row['confirmed_amount']) }}</td><td>@if($row['use'])<a class="underline" href="{{ route('crm.cash-sessions.show',$row['use']['cash_session_id']) }}" wire:navigate>Đã dùng vào quỹ</a>@else Chưa dùng @endif</td><td>{{ \Carbon\CarbonImmutable::parse($row['confirmed_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s') }}</td><td>{{ $row['evidence_note'] }}</td></tr>@empty<tr><td colspan="5">Chưa có nguồn tiền đã xác nhận.</td></tr>@endforelse</tbody></x-crm.table>
    {{ $rows->links() }}
</x-crm.financial-command>
