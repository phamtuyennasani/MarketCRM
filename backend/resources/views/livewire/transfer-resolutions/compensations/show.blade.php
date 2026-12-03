<div class="min-w-0 w-full space-y-6" dusk="compensation-show">
    @php($productLine = collect($transfer['lines'])->firstWhere('transfer_line_id', $compensation['transfer_line_id']))
    <a href="{{ route('crm.transfers.show', $transfer['id']) }}" wire:navigate class="text-sm underline">← {{ $transfer['code'] }}</a>
    <header class="flex flex-wrap justify-between gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-800">
        <div class="space-y-2">
            <p class="text-sm text-zinc-500">{{ $transfer['source_site']['name'] }} → {{ $transfer['destination_site']['name'] }}</p>
            <h1 class="text-2xl font-semibold">Đối soát · {{ $compensation['code'] }}</h1>
            <p class="text-sm" dusk="compensation-status">{{ match($compensation['status']) {'POSTED'=>'Đã ghi toàn bộ chứng từ', 'CANCELLED'=>'Đã hủy hồ sơ chưa ghi kho', default=>$compensation['ready_to_apply'] ? 'Đủ điều kiện, chờ xác nhận ghi sổ' : 'Đang chờ xử lý'} }}</p>
            @if($productLine)
                <p class="text-sm">{{ $productLine['product']['name'] }} · Lô <span class="font-mono">{{ $productLine['lot']['lot_code'] }}</span></p>
                <p class="text-sm text-zinc-500">Ghi xuất gốc {{ \App\Support\Decimal\Quantity::of($productLine['dispatched_qty'])->minus(\App\Support\Decimal\Quantity::of($productLine['additional_dispatched_qty']))->toString() }} kg · xuất bổ sung {{ $productLine['additional_dispatched_qty'] }} kg.</p>
            @endif
        </div>
        <div class="flex flex-wrap content-start gap-3">
            <flux:button wire:click="$refresh" dusk="compensation-refresh">Đọc lại trạng thái</flux:button>
            @if(($compensation['permissions']['confirm_source'] && session('crm.site_id') === $transfer['source_site_id']) || ($compensation['permissions']['confirm_destination'] && session('crm.site_id') === $transfer['destination_site_id']))
                <flux:button :href="route('crm.transfers.compensations.confirm', [$transfer['id'], $compensation['id']])" wire:navigate dusk="compensation-confirm-basis">Xác nhận căn cứ tại điểm này</flux:button>
            @endif
            @if(in_array(session('crm.site_id'), $compensation['permissions']['resolve_sites'], true))
                <flux:button :href="route('crm.transfers.compensations.apply', [$transfer['id'], $compensation['id']])" wire:navigate variant="primary" dusk="compensation-apply">Kiểm tra và tiếp tục</flux:button>
            @endif
            @if(in_array(session('crm.site_id'), $compensation['permissions']['cancel_sites'], true))
                <flux:button :href="route('crm.transfers.compensations.cancel', [$transfer['id'], $compensation['id']])" wire:navigate dusk="compensation-cancel">Hủy hồ sơ</flux:button>
            @endif
        </div>
    </header>
    <dl class="grid grid-cols-2 gap-5 rounded-lg border border-zinc-200 p-5 md:grid-cols-4 dark:border-zinc-800">
        <div><dt class="text-sm text-zinc-500">Số lượng đối soát</dt><dd class="mt-2 font-mono text-lg" dusk="compensation-qty">{{ $compensation['qty'] }} kg</dd></div>
        <div><dt class="text-sm text-zinc-500">Nguồn còn bán được</dt><dd class="mt-2 font-mono text-lg">{{ $compensation['source_available_qty'] }} kg</dd></div>
        <div><dt class="text-sm text-zinc-500">Còn đang chuyển cả chuyến</dt><dd class="mt-2 font-mono text-lg">{{ $transfer['totals']['transit_qty'] }} kg</dd></div>
        <div><dt class="text-sm text-zinc-500">Quan sát chưa xác minh cả chuyến</dt><dd class="mt-2 font-mono text-lg" dusk="compensation-unresolved">{{ $transfer['totals']['excess_qty'] }} kg</dd></div>
    </dl>
    @if($compensation['status'] === 'WAITING' && $compensation['wait_reasons'])
        <section class="space-y-3 rounded-lg border border-amber-300 p-5" dusk="compensation-waiting">
            <h2 class="font-semibold">Việc cần xử lý trước khi ghi kho</h2>
            @foreach($compensation['wait_reasons'] as $reason)
                <p class="text-sm"><strong>{{ $reason['endpoint'] === 'SOURCE' ? $transfer['source_site']['name'] : $transfer['destination_site']['name'] }}:</strong> {{ $reason['message'] }}</p>
            @endforeach
            <p class="text-sm">Chưa ghi bù, xuất hoặc nhận bổ sung. Khi đủ điều kiện, mở “Kiểm tra và tiếp tục” để xác nhận lại toàn bộ chuỗi.</p>
        </section>
    @endif
    <div class="grid gap-5 md:grid-cols-2">
        <section class="space-y-3 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800">
            <h2 class="font-semibold">Căn cứ gốc</h2>
            <p class="whitespace-pre-wrap text-sm">{{ $compensation['reason'] }}</p>
            <a href="{{ route('crm.transfer-discrepancies.show', $compensation['discrepancy_id']) }}" class="block text-sm underline" wire:navigate>Mở khai báo nhận thừa</a>
            @if($compensation['correction'])
                <p class="text-sm">Điều chỉnh kiểm kê {{ $compensation['correction']['code'] }}: <span class="font-mono">{{ $compensation['correction']['qty_delta'] }} kg</span>.</p>
                <p class="text-sm">Còn được bù theo chứng từ này: <span class="font-mono">{{ $compensation['correction']['remaining_qty'] }} kg</span>.</p>
                @if($compensation['correction']['can_view_count'])
                    <a href="{{ route('crm.stock-counts.show', $compensation['correction']['count_id']) }}" class="block text-sm underline" wire:navigate>Mở {{ $compensation['correction']['count_code'] }}</a>
                    <a href="{{ route('crm.shifts.close-report', $compensation['correction']['shift_id']) }}" class="block text-sm underline" wire:navigate>Mở biên bản chốt ca gốc</a>
                @endif
            @else
                <p class="text-sm">Nguồn xác nhận hàng gửi thêm còn đủ tồn ghi sổ. Không bù điều chỉnh kiểm kê.</p>
            @endif
            <p class="text-sm text-zinc-500">Phiếu xuất, lần nhận và biên bản chốt cũ được giữ nguyên. Các chứng từ mới liên kết hồ sơ này.</p>
        </section>
        <section class="space-y-4 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800">
            <h2 class="font-semibold">Chuỗi chứng từ</h2>
            @foreach($compensation['chain'] as $step)
                <div class="border-l-2 border-zinc-200 pl-4 text-sm dark:border-zinc-700">
                    <p class="font-medium">{{ match($step['stage']) {'COUNT_CORRECTION'=>'Bù phần điều chỉnh sai tại nguồn', 'SUPPLEMENT_DISPATCH'=>'Xuất bổ sung cùng lô', default=>'Nhận bổ sung tại đích'} }}</p>
                    <p class="mt-1 font-mono">{{ $step['qty'] }} kg · {{ $step['condition'] === 'SELLABLE' ? 'Bán được' : 'Tạm giữ' }}</p>
                </div>
            @endforeach
            @foreach(['SOURCE'=>'Nguồn', 'DESTINATION'=>'Đích'] as $endpoint=>$label)
                <p class="text-sm text-zinc-500">{{ $label }}: {{ $compensation['shifts'][$endpoint]['period']['label'] ?? 'Chưa có ca' }} · {{ match($compensation['shifts'][$endpoint]['status'] ?? '') {'OPEN'=>'Đang mở', 'COUNTING'=>'Đang kiểm kê', default=>'Chưa thể ghi kho'} }}</p>
            @endforeach
        </section>
    </div>
    <section class="space-y-4">
        <h2 class="text-lg font-semibold">Xác nhận hai đầu</h2>
        @forelse($compensation['confirmations'] as $confirmation)
            <article class="space-y-2 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800">
                <p class="font-medium">{{ $confirmation['endpoint'] === 'SOURCE' ? 'Nguồn' : 'Đích' }} · {{ $confirmation['actor']['name'] }}</p>
                <p class="text-sm">{{ $confirmation['used'] ? 'Đã dùng để ghi sổ' : ($confirmation['current'] ? 'Căn cứ còn hiệu lực' : 'Cần xác nhận lại nếu tiếp tục dùng căn cứ này') }}</p>
                <p class="text-sm text-zinc-500">{{ \Carbon\CarbonImmutable::parse($confirmation['confirmed_at'])->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i') }}</p>
                <p class="whitespace-pre-wrap text-sm">{{ $confirmation['proof_note'] }}</p>
            </article>
        @empty
            <p class="text-sm text-zinc-500">Chưa có xác nhận. Mỗi đầu kiểm tra chứng từ của mình trước khi ghi kho.</p>
        @endforelse
    </section>
    <section class="space-y-4">
        <h2 class="text-lg font-semibold">Các chứng từ đã ghi sổ</h2>
        @forelse($compensation['postings'] as $posting)
            <a href="{{ route('crm.transfers.compensations.posting', [$transfer['id'], $compensation['id'], $posting['id']]) }}" class="block space-y-2 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800" wire:navigate dusk="compensation-posting-{{ $posting['stage'] }}">
                <p class="font-medium underline">{{ $posting['code'] }}</p>
                <p class="text-sm">{{ match($posting['stage']) {'COUNT_CORRECTION'=>'Bù kiểm kê', 'SUPPLEMENT_DISPATCH'=>'Xuất bổ sung', default=>'Nhận bổ sung'} }} · {{ $posting['qty'] }} kg · {{ $posting['actor']['name'] }}</p>
            </a>
        @empty
            <p class="text-sm text-zinc-500">Chưa ghi chứng từ kho nào từ hồ sơ này.</p>
        @endforelse
    </section>
    @if($compensation['status'] === 'CANCELLED')
        <p class="rounded-lg border border-zinc-200 p-5 text-sm dark:border-zinc-800">Lý do hủy: {{ $compensation['cancellation_reason'] }}. Không có bút ghi kho từ hồ sơ này.</p>
    @endif
</div>
