<div class="min-w-0 w-full space-y-6" dusk="lot-costs">
    <header class="border-b border-zinc-200 pb-6 dark:border-zinc-800">
        <p class="mb-2 text-sm text-zinc-500">Giá nhập theo lô · {{ $site ? $site->code.' · '.$site->name : 'Tất cả sạp' }}</p>
        <h1 class="text-2xl font-semibold">Bổ sung giá nhập</h1>
        <p class="mt-2 max-w-3xl text-sm text-zinc-500">Giá áp dụng cho toàn bộ lô tại các điểm bán, kể cả phần đã bán và điều chuyển. Mỗi lô được lưu độc lập. Giá 0 là đã biết giá; để trống để bỏ qua.</p>
    </header>
    @if($site && !$contextMatches)
        <p role="status" class="border-l-4 border-amber-500 bg-amber-50 p-4 text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-100" dusk="cost-site-mismatch">Danh sách này thuộc điểm {{ $site->code }} · {{ $site->name }}. Chọn đúng điểm làm việc ở thanh trên trước khi nhập giá; nội dung đã chuẩn bị được giữ theo điểm ban đầu.</p>
    @endif
    <div class="flex flex-wrap items-end gap-4">
        <x-crm.site-filter :sites="$sites" wire:model.live="siteId" :disabled="$intents !== []" />
        <flux:input wire:model.live.debounce.300ms="search" label="Tìm mã lô hoặc sản phẩm" dusk="cost-search" />
        <label class="text-sm">Trạng thái
            <select wire:model.live="status" dusk="cost-status" class="mt-1 block rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700">
                <option value="PENDING">Chưa có giá</option><option value="KNOWN">Đã có giá</option><option value="ALL">Tất cả</option>
            </select>
        </label>
        <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" wire:model.live="overdue" /> Chỉ lô quá hẹn</label>
        @if($suppliers->isNotEmpty())
            <label class="text-sm">Nhà cung cấp<select wire:model.live="supplierId" class="mt-1 block rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700"><option value="">Tất cả nhà cung cấp</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }}</option>@endforeach</select></label>
        @endif
        <flux:input type="date" wire:model.live="fromDate" label="Ngày nhận lô từ" />
        <flux:input type="date" wire:model.live="toDate" label="Đến ngày nhận lô" />
    </div>
    @if($errors->any())
        <div role="alert" class="rounded-md border border-red-300 p-4 text-sm text-red-800 dark:text-red-300">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
    @endif
    @if($outcomes)
        <div role="status" dusk="cost-outcomes" class="space-y-2 border-l-4 border-zinc-400 bg-zinc-50 p-4 text-sm dark:bg-zinc-900">
            @foreach($outcomes as $id => $message)
                <p><a class="underline" href="{{ route('crm.lot-costs.show', ['lot'=>$id,'site_id'=>$siteId]) }}">Xem lô</a>: {{ $message }}</p>
            @endforeach
        </div>
    @endif
    @if($intents)
        <div class="rounded-md border border-zinc-300 p-4 text-sm dark:border-zinc-700" dusk="cost-review-summary">
            <p class="font-medium">Kiểm tra lần cuối. Giá áp dụng cho toàn bộ lô tại các điểm bán.</p>
            @foreach($intents as $intent)
                <p class="mt-2">{{ $intent['lot_code'] }} · {{ \App\Support\Display\MoneyFormatter::format($intent['input']['unit_cost']) }} đ/kg · {{ $intent['input']['reason'] }}</p>
            @endforeach
            <p class="mt-3 text-zinc-500">Nội dung và mã yêu cầu đã được giữ. Nếu chưa rõ kết quả sau khi lưu, bấm lưu lại để thử đúng yêu cầu này.</p>
        </div>
    @endif
    <form wire:submit="reviewPrices" class="space-y-4">
        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-800">
            <table class="w-full text-left text-sm">
                <thead class="bg-zinc-50 text-zinc-500 dark:bg-zinc-950"><tr><th class="p-3">Lô / sản phẩm</th><th class="p-3">Hẹn giá</th><th class="p-3">Giá hiện tại</th><th class="p-3">Giá mới (đ/kg)</th><th class="p-3">Lý do / ghi chú</th></tr></thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse($rows as $row)
                        <tr wire:key="cost-{{ $row['id'] }}">
                            <td class="min-w-72 p-3"><a class="font-medium underline" href="{{ route('crm.lot-costs.show', ['lot'=>$row['id'],'site_id'=>$row['site_id']]) }}" wire:navigate>{{ $row['lot_code'] }}</a><p class="mt-1 text-zinc-500">{{ $row['product']['name'] }} · {{ $row['received_local_date'] ?? 'Chưa rõ ngày nhận' }}</p>
                                @if($row['supplier'] ?? null)
                                    <p class="mt-1 text-xs text-zinc-500">{{ $row['supplier']['name'] }}</p>
                                @endif
                                @if(isset($row['stock_qty']))
                                    <p class="mt-2 text-xs leading-5">Nhập NCC/tồn đầu {{ $row['received_qty'] }} · Bán {{ $row['sold_qty'] }} · Khách trả {{ $row['returned_qty'] }} · Hao {{ $row['waste_qty'] }} · Tồn {{ $row['stock_qty'] }} kg
                                        @if(isset($row['transit_qty']))
                                            · Đang chuyển {{ $row['transit_qty'] }} kg
                                        @endif
                                    </p>
                                @endif
                            </td>
                            <td class="p-3">{{ $row['cost_due_date'] ?? 'Chưa đặt hẹn' }}
                                @if($row['overdue'])
                                    <p class="mt-1 font-medium text-red-700 dark:text-red-400">Quá hẹn</p>
                                @endif
                            </td>
                            <td class="p-3 font-mono">{{ \App\Support\Display\MoneyFormatter::format($row['unit_cost'] ?? null, $row['cost_status']==='PENDING' ? 'Chưa có giá' : 'Trong phạm vi quyền xem') }}</td>
                            <td class="min-w-40 p-3">
                                @if($row['can_manage'] && $contextMatches)
                                    <x-crm.money-input precision="4" aria-label="Giá nhập {{ $row['lot_code'] }}" dusk="cost-price-{{ $loop->index }}" wire:model="prices.{{ $row['id'] }}.unit_cost" @disabled(isset($intents[$row['id']])) />
                                @endif
                            </td>
                            <td class="min-w-64 p-3">
                                @if($row['can_manage'] && $contextMatches)
                                    <input aria-label="Lý do {{ $row['lot_code'] }}" dusk="cost-reason-{{ $loop->index }}" wire:model="prices.{{ $row['id'] }}.reason" maxlength="500" @disabled(isset($intents[$row['id']])) class="w-full rounded-md border border-zinc-300 bg-transparent px-3 py-2 dark:border-zinc-700" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-10 text-center text-zinc-500">Không có lô trong bộ lọc và quyền tại điểm này. Lô hết hàng vẫn được liệt kê nếu chưa có giá.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-4"><p class="text-sm text-zinc-500">{{ $contextMatches ? 'Kiểm tra giá và lý do từng dòng trước khi lưu.' : 'Để nhập giá, lọc theo sạp đang thao tác.' }}</p><div class="flex flex-wrap gap-3"><flux:button type="button" wire:click="refreshVersions" wire:loading.attr="disabled">Đọc lại phiên bản lô</flux:button>
            @if($intents)
                <flux:button type="button" wire:click="savePrices" variant="primary" wire:loading.attr="disabled" dusk="cost-save">Xác nhận lưu giá từng lô</flux:button>
            @elseif($contextMatches)
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" dusk="cost-review">Kiểm tra các dòng nhập giá</flux:button>
            @endif
        </div></div>
    </form>
    {{ $rows->links() }}
</div>
