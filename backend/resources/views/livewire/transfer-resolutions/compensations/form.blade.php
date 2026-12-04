<div class="min-w-0 w-full space-y-6" dusk="compensation-form" data-crm-dirty="true" data-command-source="{{ $this->getId() }}" x-data="{ unresolved: false }" x-on:crm-command-resolved.window="if ($event.detail.source === $el.dataset.commandSource) unresolved = false">
    <a href="{{ isset($compensation) ? route('crm.transfers.compensations.show', [$transfer['id'], $compensation['id']]) : route('crm.transfers.show', $transfer['id']) }}" wire:navigate class="crm-document-reference text-sm underline">← {{ $compensation['code'] ?? $transfer['code'] }}</a>
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">{{ match($kind) {'CREATE'=>'Lập hồ sơ đối soát nhận thừa', 'CONFIRM'=>'Xác nhận căn cứ tại điểm này', 'RESOLVE'=>'Kiểm tra toàn bộ chuỗi ghi kho', default=>'Hủy hồ sơ chưa ghi kho'} }}</h1>
        <p class="text-sm text-zinc-500">{{ $transfer['source_site']['name'] }} → {{ $transfer['destination_site']['name'] }}</p>@if($siteId !== '')<p class="text-sm text-zinc-500">Thao tác tại sạp: <strong class="font-medium">{{ $sourceSide ? $transfer['source_site']['name'] : $transfer['destination_site']['name'] }}</strong></p>@endif</div></header>
    @if($siteId === '')
        <p class="text-sm text-zinc-500">{{ match($kind) {'CREATE'=>'Chọn sạp lập hồ sơ đối soát cho chuyến này.', 'CONFIRM'=>'Chọn sạp để xác nhận căn cứ tại đầu đó.', 'RESOLVE'=>'Chọn sạp thực hiện đối soát và ghi chuỗi chứng từ.', default=>'Chọn sạp thực hiện hủy hồ sơ chưa ghi kho.'} }}</p>
        <x-crm.command-site-picker :sites="$selectionSites" />
    @else
    @if($failure)
        <p role="alert" class="crm-notice text-sm text-red-700" dusk="compensation-failure" data-tone="danger">{{ $failure }}</p>
    @endif
    @if($notice)
        <p role="status" class="text-sm">{{ $notice }}</p>
    @endif
    @if($errors->any())
        <ul role="alert" class="list-inside list-disc text-sm text-red-700">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    @if(!$canWrite)
        <p class="crm-notice text-sm" data-tone="warning">Kiểm tra quyền và trạng thái hồ sơ tại điểm này. Nội dung đang nhập được giữ.</p>
    @endif
    <flux:button wire:click="refreshSource" x-bind:disabled="unresolved || $wire.pending" dusk="compensation-refresh-source">Đọc lại căn cứ và ca</flux:button>
    <aside x-show="unresolved || $wire.pending" x-cloak role="status" class="crm-notice space-y-3" dusk="compensation-pending" data-tone="warning">
        <p class="text-sm">Chưa xác định kết quả. Giữ nguyên mã hồ sơ, nội dung và mã yêu cầu.</p>
        <flux:button wire:click="lookupResult" wire:loading.attr="disabled" dusk="compensation-lookup">Tra kết quả</flux:button>
        <flux:button wire:click="retry" wire:loading.attr="disabled" dusk="compensation-retry">Thử lại cùng yêu cầu</flux:button>
    </aside>
    <div class="crm-form-grid">
        <form wire:submit="review" class="space-y-4">
            <fieldset class="space-y-4" x-bind:disabled="unresolved || $wire.pending || {{ $canWrite ? 'false' : 'true' }}">
                @if($kind === 'CREATE')
                    <p class="text-sm leading-6">Phần cân thừa chưa thành tồn bán được. Chọn đúng lô và căn cứ nguồn; hai điểm xác nhận trước khi ghi bù hoặc xuất nhận bổ sung.</p>
                    <label class="block text-sm">Phần nhận thừa
                        <select wire:model.live="form.discrepancy_id" required class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700" dusk="compensation-discrepancy">
                            <option value="">Chọn sản phẩm và lô</option>
                            @foreach($transfer['discrepancies'] as $discrepancy)
                                @if($discrepancy['type'] === 'EXCESS' && $discrepancy['status'] === 'OPEN')
                                    @php($productLine = collect($transfer['lines'])->firstWhere('transfer_line_id', $discrepancy['transfer_line_id']))
                                    <option value="{{ $discrepancy['id'] }}">{{ $productLine['product']['name'] ?? '' }} · {{ $productLine['lot']['lot_code'] ?? '' }} · còn {{ $discrepancy['unresolved_qty'] }} kg</option>
                                @endif
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm">Căn cứ tại nguồn
                        <select wire:model.live="form.mode" class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700" dusk="compensation-mode">
                            <option value="COUNT_CORRECTION">Nguồn đã chốt kiểm kê, cần bù điều chỉnh sai</option>
                            <option value="AVAILABLE_STOCK">Nguồn còn đủ tồn ghi sổ để xuất bổ sung</option>
                        </select>
                    </label>
                    @if($form['mode'] === 'COUNT_CORRECTION')
                        @php($selectedDiscrepancy = collect($transfer['discrepancies'])->firstWhere('id', $form['discrepancy_id']))
                        @php($selectedLine = collect($transfer['lines'])->firstWhere('transfer_line_id', $selectedDiscrepancy['transfer_line_id'] ?? ''))
                        <label class="block text-sm">Điều chỉnh âm đã chốt của đúng lô
                            <select wire:model="form.correction_of_line_id" required class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700" dusk="compensation-correction">
                                <option value="">Chọn chứng từ gốc</option>
                                @foreach($corrections as $correction)
                                    @if(($selectedLine['lot_id'] ?? null) === $correction['lot_id'])
                                        <option value="{{ $correction['id'] }}">{{ $correction['code'] }} · {{ $correction['qty_delta'] }} kg · còn được bù {{ $correction['remaining_qty'] }} kg</option>
                                    @endif
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <flux:input wire:model="form.qty" label="Kg net cần đối soát" inputmode="decimal" required dusk="compensation-qty-input"/>
                    <label class="block text-sm">Tình trạng nhận tại đích
                        <select wire:model="form.receipt_condition" class="mt-2 block w-full rounded-md border border-zinc-300 bg-transparent p-2 dark:border-zinc-700" dusk="compensation-condition">
                            <option value="SELLABLE">Bán được</option><option value="HOLD">Tạm giữ</option>
                        </select>
                    </label>
                    <flux:textarea wire:model="form.reason" label="Nguyên nhân và căn cứ đối soát" rows="4" required dusk="compensation-reason"/>
                @elseif($kind === 'CONFIRM')
                    <p class="text-sm leading-6">Bạn xác nhận căn cứ của <strong>{{ $sourceSide ? $transfer['source_site']['name'] : $transfer['destination_site']['name'] }}</strong> cho {{ $compensation['qty'] }} kg. Xác nhận chưa tạo bút ghi kho.</p>
                    @if($sourceSide && $compensation['correction'])
                        <p class="text-sm">Điều chỉnh gốc {{ $compensation['correction']['code'] }}: {{ $compensation['correction']['qty_delta'] }} kg; còn được bù {{ $compensation['correction']['remaining_qty'] }} kg.</p>
                    @elseif($sourceSide)
                        <p class="text-sm">Nguồn hiện còn bán được {{ $compensation['source_available_qty'] }} kg.</p>
                    @else
                        <p class="text-sm">Đối chiếu phần cân thực tế và vị trí giữ hàng theo khai báo nhận thừa.</p>
                    @endif
                    <flux:textarea wire:model="form.proof_note" label="Kết quả xác minh và căn cứ tại điểm này" required rows="5" dusk="compensation-proof"/>
                @elseif($kind === 'RESOLVE')
                    <p class="text-sm leading-6">Kiểm tra tất cả bút ghi, ca hiện tại và xác nhận hai đầu. Nếu còn vướng điều kiện, chỉ lưu trạng thái chờ và chưa ghi bất kỳ bước kho nào.</p>
                    <p class="font-mono">{{ $compensation['qty'] }} kg · {{ $compensation['mode'] === 'COUNT_CORRECTION' ? 'Bù kiểm kê → xuất bổ sung → nhận bổ sung' : 'Xuất bổ sung → nhận bổ sung' }}</p>
                @else
                    <p class="text-sm leading-6">Chỉ hủy hồ sơ chưa ghi kho. Chứng từ xuất, nhận, kiểm kê gốc và mọi xác nhận vẫn được giữ trong lịch sử.</p>
                    <flux:textarea wire:model="form.reason" label="Lý do hủy hồ sơ" required rows="4" dusk="compensation-reason"/>
                @endif
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" dusk="compensation-review">Kiểm tra trước khi xác nhận</flux:button>
            </fieldset>
        </form>
        <aside class="crm-preview-panel space-y-4" dusk="compensation-preview">
            <h2 class="text-lg font-semibold">Nội dung cần xác nhận</h2>
            @if($reviewedInput)
                @if($kind === 'RESOLVE')
                    @foreach($preview['chain'] as $step)
                        <p class="text-sm">{{ match($step['stage']) {'COUNT_CORRECTION'=>'Bù tại nguồn', 'SUPPLEMENT_DISPATCH'=>'Xuất bổ sung', default=>'Nhận bổ sung tại đích'} }}: <span class="font-mono">{{ $step['qty'] }} kg</span></p>
                    @endforeach
                    @foreach($preview['wait_reasons'] as $reason)
                        <p class="text-sm text-amber-700">{{ $reason['message'] }}</p>
                    @endforeach
                    <p class="text-sm">{{ $preview['wait_reasons'] ? 'Chỉ lưu trạng thái chờ; chưa ghi kho.' : 'Toàn bộ chuỗi được ghi cùng lúc. Một bước không hợp lệ thì không ghi bước nào.' }}</p>
                @else
                    @foreach(['qty'=>'Số kg', 'mode'=>'Căn cứ', 'reason'=>'Lý do', 'proof_note'=>'Xác minh'] as $field=>$label)
                        @if(isset($reviewedInput[$field]))
                            <p class="whitespace-pre-wrap text-sm">{{ $label }}: {{ $field === 'mode' ? ($reviewedInput[$field] === 'COUNT_CORRECTION' ? 'Bù điều chỉnh kiểm kê gốc' : 'Nguồn còn tồn ghi sổ') : $reviewedInput[$field] }}</p>
                        @endif
                    @endforeach
                @endif
                @if(!$needsReview)
                    <flux:button wire:click="post" x-on:click="unresolved = true" x-show="!unresolved && !$wire.pending" variant="primary" wire:loading.attr="disabled" dusk="compensation-post">{{ $kind === 'RESOLVE' && ($preview['wait_reasons'] ?? []) ? 'Lưu trạng thái chờ' : 'Xác nhận ghi chứng từ' }}</flux:button>
                @endif
            @else
                <p class="text-sm text-zinc-500">Kiểm tra nội dung để xem bước tiếp theo. Không tự áp dụng khi một điểm vừa mở ca.</p>
            @endif
        </aside>
    </div>
    @endif
</div>
