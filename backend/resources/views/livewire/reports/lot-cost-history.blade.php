<div class="min-w-0 w-full space-y-6" dusk="lot-cost-history">
    <header class="border-b border-zinc-200 pb-6 dark:border-zinc-800"><p class="mb-2 text-sm text-zinc-500">{{ $entry['product_name'] }}</p><h1 class="text-2xl font-semibold">{{ $entry['lot_code'] }} · Lịch sử giá nhập</h1><p class="mt-2 text-sm">{{ $entry['cost_status']==='PENDING' ? 'Chưa có giá' : 'Đã có giá' }} · Hẹn giá: {{ $entry['cost_due_date'] ?? 'Không đặt hẹn' }}</p><p class="mt-2 text-sm text-zinc-500">Trạng thái tính giá vốn: {{ ['PENDING'=>'Chờ tính','RUNNING'=>'Đang tính','COMPLETED'=>'Đã tính','FAILED'=>'Cần kiểm tra tác vụ'][$entry['valuation_status']] ?? 'Chưa có yêu cầu' }}. Số liệu báo cáo được đọc trực tiếp từ sổ kho theo mốc đã chọn.</p></header>
    <flux:button :href="route('crm.lot-costs.index', ['site_id' => $entry['site_id']])" wire:navigate>Bổ sung hoặc sửa giá</flux:button>
    @if($entry['can_view'])
        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-800"><table class="w-full text-left text-sm"><thead><tr><th class="p-3">Phiên bản</th><th class="p-3">Đơn giá đ/kg</th><th class="p-3">Ghi nhận</th><th class="p-3">Người nhập</th><th class="p-3">Lý do</th></tr></thead><tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
            @forelse($entry['history'] as $cost)
                <tr><td class="p-3">{{ $cost['version'] }}</td><td class="p-3 font-mono">{{ \App\Support\Display\MoneyFormatter::format($cost['unit_cost']) }}</td><td class="p-3">{{ \Carbon\CarbonImmutable::parse($cost['recorded_at'], 'UTC')->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s') }}</td><td class="p-3">{{ $cost['actor_name'] }}</td><td class="p-3">{{ $cost['reason'] }}</td></tr>
            @empty
                <tr><td colspan="5" class="p-8 text-zinc-500">Lô đang chờ bổ sung giá nhập.</td></tr>
            @endforelse
        </tbody></table></div>
    @else
        <p class="text-sm text-zinc-500">Tài khoản cần quyền xem giá để đọc lịch sử giá nhập.</p>
    @endif
</div>
