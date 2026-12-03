<div class="min-w-0 w-full space-y-6" dusk="lot-cost-history">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><p class="mb-2 text-sm text-zinc-500">{{ $entry['product_name'] }}</p><h1 class="text-2xl font-semibold">{{ $entry['lot_code'] }} · Lịch sử giá nhập</h1><p class="mt-2 text-sm">{{ $entry['cost_status']==='PENDING' ? 'Chưa có giá' : 'Đã có giá' }} · Hẹn giá: {{ $entry['cost_due_date'] ?? 'Không đặt hẹn' }}</p><p class="mt-2 text-sm text-zinc-500">Trạng thái tính giá vốn: {{ ['PENDING'=>'Chờ tính','RUNNING'=>'Đang tính','COMPLETED'=>'Đã tính','FAILED'=>'Cần kiểm tra tác vụ'][$entry['valuation_status']] ?? 'Chưa có yêu cầu' }}. Số liệu báo cáo được đọc trực tiếp từ sổ kho theo mốc đã chọn.</p></div></header>
    <flux:button :href="route('crm.lot-costs.index', ['site_id' => $entry['site_id']])" wire:navigate>Bổ sung hoặc sửa giá</flux:button>
    @if($entry['can_view'])
        <x-crm.table label="Dữ liệu nhập hàng và giá nhập"><thead><tr><th>Phiên bản</th><th class="crm-numeric">Đơn giá đ/kg</th><th>Ghi nhận</th><th>Người nhập</th><th>Lý do</th></tr></thead><tbody>
            @forelse($entry['history'] as $cost)
                <tr><td>{{ $cost['version'] }}</td><td class="crm-numeric font-mono">{{ \App\Support\Display\MoneyFormatter::format($cost['unit_cost']) }}</td><td>{{ \Carbon\CarbonImmutable::parse($cost['recorded_at'], 'UTC')->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s') }}</td><td>{{ $cost['actor_name'] }}</td><td>{{ $cost['reason'] }}</td></tr>
            @empty
                <tr><td colspan="5" class="text-zinc-500">Lô đang chờ bổ sung giá nhập.</td></tr>
            @endforelse
        </tbody></x-crm.table>
    @else
        <p class="text-sm text-zinc-500">Tài khoản cần quyền xem giá để đọc lịch sử giá nhập.</p>
    @endif
</div>
